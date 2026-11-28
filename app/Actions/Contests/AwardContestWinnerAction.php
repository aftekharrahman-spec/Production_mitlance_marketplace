<?php

namespace App\Actions\Contests;

use App\Actions\Billing\IssueInvoiceForPaymentAction;
use App\Enums\ContestBidStatus;
use App\Enums\ContestStatus;
use App\Enums\PaymentStatus;
use App\Models\Contest;
use App\Models\ContestBid;
use App\Models\Payment;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\AuditLogger;
use App\Services\Contests\ContestScoringService;
use App\Services\EscrowLedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AwardContestWinnerAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
        private readonly IssueInvoiceForPaymentAction $invoices,
        private readonly ContestScoringService $scoring,
        private readonly AuditLogger $audit,
    ) {}

    public function execute(Contest $contest, ContestBid $winningBid, User $actor): Contest
    {
        if ($winningBid->contest_id !== $contest->id) {
            throw ValidationException::withMessages(['bid' => __('Selected bid does not belong to this contest.')]);
        }

        /** @var Contest $updated */
        $updated = DB::transaction(function () use ($contest, $winningBid, $actor): Contest {
            /** @var Contest $lockedContest */
            $lockedContest = Contest::query()->whereKey($contest->id)->lockForUpdate()->firstOrFail();

            if (! $lockedContest->status->canAwardWinner()) {
                throw ValidationException::withMessages([
                    'contest' => __('This contest cannot be awarded in its current status (:status).', [
                        'status' => $lockedContest->status->label(),
                    ]),
                ]);
            }

            /** @var ContestBid $lockedBid */
            $lockedBid = ContestBid::query()
                ->whereKey($winningBid->id)
                ->where('contest_id', $lockedContest->id)
                ->with('seller')
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedBid->status->canBeAwarded()) {
                throw ValidationException::withMessages(['bid' => __('This bid is no longer eligible to win.')]);
            }

            $now = CarbonImmutable::now();

            $lockedBid->forceFill([
                'status' => ContestBidStatus::Winner,
                'awarded_at' => $now,
            ])->save();

            // Mark other submitted/shortlisted entries as declined
            $otherBids = $lockedContest->bids()
                ->where('id', '!=', $lockedBid->id)
                ->whereIn('status', [ContestBidStatus::Submitted->value, ContestBidStatus::Shortlisted->value])
                ->with('seller')
                ->get();

            foreach ($otherBids as $other) {
                $other->forceFill(['status' => ContestBidStatus::Declined])->save();
            }

            $commissionPercent = PlatformSetting::contestRules()['contest_commission_percent'];
            $commissionCents = (int) round($lockedContest->prize_cents * ($commissionPercent / 100));
            $sellerNetCents = max(0, $lockedContest->prize_cents - $commissionCents);

            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'order_id' => null,
                'purpose' => 'contest_prize',
                'buyer_id' => $lockedContest->buyer_id,
                'gateway' => 'sandbox',
                'provider_payment_id' => 'pi_cnt_'.Str::random(24),
                'idempotency_key' => 'cnt_award_'.$lockedContest->id.'_'.$lockedBid->id,
                'amount_cents' => $lockedContest->prize_cents,
                'currency' => $lockedContest->currency,
                'status' => PaymentStatus::Succeeded,
                'paid_at' => $now,
            ]);

            $this->ledger->recordContestPrizeAward(
                contest: $lockedContest,
                winner: $lockedBid->seller,
                payment: $payment,
                commissionCents: $commissionCents,
            );

            $this->invoices->execute(
                payment: $payment,
                counterpartyId: $lockedBid->seller_id,
                subtotalCents: $lockedContest->prize_cents,
                feeCents: 0,
                customLines: [
                    [
                        'description' => "Contest Prize Award ({$lockedContest->contest_number}): {$lockedContest->title}",
                        'qty' => 1,
                        'unit_cents' => $lockedContest->prize_cents,
                        'total_cents' => $lockedContest->prize_cents,
                    ],
                ],
            );

            $lockedContest->forceFill([
                'status' => ContestStatus::Awarded,
                'winner_bid_id' => $lockedBid->id,
                'winner_user_id' => $lockedBid->seller_id,
                'awarded_at' => $now,
                'closed_at' => $now,
            ])->save();

            $this->scoring->recomputeContest($lockedContest);

            $this->audit->log(
                action: 'contest.winner_awarded',
                summary: "Awarded contest {$lockedContest->contest_number} winner @".($lockedBid->seller->username ?? $lockedBid->seller->email),
                actor: $actor,
                auditable: $lockedContest,
                metadata: [
                    'contest_number' => $lockedContest->contest_number,
                    'winner_bid_id' => $lockedBid->id,
                    'winner_user_id' => $lockedBid->seller_id,
                    'bidcoins_spent' => $lockedBid->bidcoins_spent,
                    'prize_cents' => $lockedContest->prize_cents,
                    'commission_cents' => $commissionCents,
                    'seller_net_cents' => $sellerNetCents,
                ],
            );

            $lockedBid->seller->notify(new MarketplaceAlert(
                category: 'orders',
                title: "You won contest {$lockedContest->contest_number}!",
                body: 'Congratulations! Your application won "'.$lockedContest->title.'" ($'.number_format($sellerNetCents / 100, 2).' net prize released to pending clearance).',
                actionUrl: route('seller.contests.index', absolute: false),
                actionLabel: 'View My Contest Wins',
                meta: ['contest_id' => $lockedContest->id, 'bid_id' => $lockedBid->id],
            ));

            foreach ($otherBids as $other) {
                $other->seller->notify(new MarketplaceAlert(
                    category: 'orders',
                    title: "Contest awarded: {$lockedContest->title}",
                    body: 'The buyer selected a winning application for this contest. Explore new open contests to keep competing.',
                    actionUrl: route('contests.index', absolute: false),
                    actionLabel: 'Browse Open Contests',
                    meta: ['contest_id' => $lockedContest->id],
                ));
            }

            return $lockedContest;
        });

        return $updated;
    }
}
