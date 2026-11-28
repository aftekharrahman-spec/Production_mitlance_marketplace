<?php

namespace App\Services\Contests;

use App\Actions\Billing\IssueInvoiceForPaymentAction;
use App\Enums\ContestBidStatus;
use App\Enums\PaymentStatus;
use App\Models\BidcoinTransaction;
use App\Models\Contest;
use App\Models\ContestBid;
use App\Models\Payment;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EscrowLedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BidcoinService
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
        private readonly IssueInvoiceForPaymentAction $invoices,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<array{key: string, label: string, bidcoins: int, bonus_bidcoins: int, total_bidcoins: int, price_cents: int, badge: string|null}>
     */
    public function packs(): array
    {
        return array_map(static function (array $pack): array {
            return [
                ...$pack,
                'total_bidcoins' => $pack['bidcoins'] + $pack['bonus_bidcoins'],
            ];
        }, PlatformSetting::bidcoinPacks());
    }

    /**
     * @return array{key: string, label: string, bidcoins: int, bonus_bidcoins: int, total_bidcoins: int, price_cents: int, badge: string|null}|null
     */
    public function findPack(string $key): ?array
    {
        foreach ($this->packs() as $pack) {
            if ($pack['key'] === $key) {
                return $pack;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function debit(
        User $user,
        int $amount,
        string $type,
        string $description,
        ?string $refType = null,
        ?int $refId = null,
        ?User $actor = null,
        ?array $meta = null,
    ): BidcoinTransaction {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['bidcoins' => __('Bidcoin amount must be positive.')]);
        }

        /** @var BidcoinTransaction $tx */
        $tx = DB::transaction(function () use ($user, $amount, $type, $description, $refType, $refId, $actor, $meta): BidcoinTransaction {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($locked->bidcoin_balance < $amount) {
                throw ValidationException::withMessages([
                    'bidcoins' => __('Insufficient Bidcoin balance (:have available, :need required).', [
                        'have' => $locked->bidcoin_balance,
                        'need' => $amount,
                    ]),
                ]);
            }

            $nextBalance = $locked->bidcoin_balance - $amount;
            $locked->forceFill(['bidcoin_balance' => $nextBalance])->save();

            return BidcoinTransaction::query()->create([
                'user_id' => $locked->id,
                'delta' => -$amount,
                'balance_after' => $nextBalance,
                'type' => $type,
                'reference_type' => $refType,
                'reference_id' => $refId,
                'actor_id' => $actor?->id,
                'description' => $description,
                'meta' => $meta,
            ]);
        });

        $user->forceFill(['bidcoin_balance' => $tx->balance_after])->syncOriginalAttribute('bidcoin_balance');

        return $tx;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function credit(
        User $user,
        int $amount,
        string $type,
        string $description,
        ?string $refType = null,
        ?int $refId = null,
        ?int $amountCents = null,
        ?User $actor = null,
        ?array $meta = null,
    ): BidcoinTransaction {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['bidcoins' => __('Bidcoin amount must be positive.')]);
        }

        /** @var BidcoinTransaction $tx */
        $tx = DB::transaction(function () use ($user, $amount, $type, $description, $refType, $refId, $amountCents, $actor, $meta): BidcoinTransaction {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $nextBalance = $locked->bidcoin_balance + $amount;
            $locked->forceFill(['bidcoin_balance' => $nextBalance])->save();

            return BidcoinTransaction::query()->create([
                'user_id' => $locked->id,
                'delta' => $amount,
                'balance_after' => $nextBalance,
                'type' => $type,
                'reference_type' => $refType,
                'reference_id' => $refId,
                'amount_cents' => $amountCents,
                'actor_id' => $actor?->id,
                'description' => $description,
                'meta' => $meta,
            ]);
        });

        $user->forceFill(['bidcoin_balance' => $tx->balance_after])->syncOriginalAttribute('bidcoin_balance');

        return $tx;
    }

    /**
     * Create a Pending Payment with a server-authoritative Bidcoin pack price snapshot
     * prior to redirecting the seller to Stripe Hosted Checkout.
     * Zero Bidcoins are credited until Stripe verifies payment completion.
     *
     * @return array{payment: Payment, pack: array{key: string, label: string, bidcoins: int, bonus_bidcoins: int, total_bidcoins: int, price_cents: int, badge: string|null}}
     */
    public function createPendingStripePackPayment(User $seller, string $packKey): array
    {
        $pack = $this->findPack($packKey);
        if ($pack === null) {
            throw ValidationException::withMessages(['pack_key' => __('Invalid Bidcoin pack selected.')]);
        }

        /** @var Payment $payment */
        $payment = Payment::query()->create([
            'order_id' => null,
            'purpose' => 'bidcoins',
            'buyer_id' => $seller->id,
            'gateway' => 'stripe',
            'idempotency_key' => 'bdc_'.$seller->id.'_'.Str::uuid()->toString(),
            'amount_cents' => $pack['price_cents'],
            'currency' => 'USD',
            'status' => PaymentStatus::Pending,
            'payload' => [
                'pack_key' => $pack['key'],
                'pack' => $pack,
            ],
        ]);

        return [
            'payment' => $payment,
            'pack' => $pack,
        ];
    }

    /**
     * Sandbox-only immediate pack credit (strictly gated behind PaymentGatewayManager::isSandboxAllowed()).
     *
     * @return array{payment: Payment, transaction: BidcoinTransaction, total_bidcoins: int}
     */
    public function purchasePack(User $seller, string $packKey): array
    {
        $pack = $this->findPack($packKey);
        if ($pack === null) {
            throw ValidationException::withMessages(['pack_key' => __('Invalid Bidcoin pack selected.')]);
        }

        $totalBidcoins = $pack['total_bidcoins'];

        return DB::transaction(function () use ($seller, $pack, $totalBidcoins): array {
            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'order_id' => null,
                'purpose' => 'bidcoins',
                'buyer_id' => $seller->id,
                'gateway' => 'sandbox',
                'provider_payment_id' => 'pi_bdc_'.Str::random(24),
                'idempotency_key' => 'bdc_'.$seller->id.'_'.Str::uuid()->toString(),
                'amount_cents' => $pack['price_cents'],
                'currency' => 'USD',
                'status' => PaymentStatus::Succeeded,
                'paid_at' => CarbonImmutable::now(),
            ]);

            $this->ledger->recordBidcoinPurchase($seller, $payment, $pack['label'], $totalBidcoins);

            $tx = $this->credit(
                user: $seller,
                amount: $totalBidcoins,
                type: 'pack_purchase',
                description: "Purchased {$pack['label']} ({$pack['bidcoins']} + {$pack['bonus_bidcoins']} bonus Bidcoins)",
                refType: Payment::class,
                refId: $payment->id,
                amountCents: $pack['price_cents'],
                meta: [
                    'pack_key' => $pack['key'],
                    'base_bidcoins' => $pack['bidcoins'],
                    'bonus_bidcoins' => $pack['bonus_bidcoins'],
                ],
            );

            $this->invoices->execute(
                payment: $payment,
                counterpartyId: null,
                subtotalCents: $pack['price_cents'],
                feeCents: 0,
                customLines: [
                    [
                        'description' => "Bidcoin Pack: {$pack['label']} ({$totalBidcoins} Bidcoins)",
                        'qty' => 1,
                        'unit_cents' => $pack['price_cents'],
                        'total_cents' => $pack['price_cents'],
                    ],
                ],
            );

            return [
                'payment' => $payment,
                'transaction' => $tx,
                'total_bidcoins' => $totalBidcoins,
            ];
        });
    }

    public function adminAdjust(User $actor, User $target, string $direction, int $amount, string $reason): BidcoinTransaction
    {
        $cleanReason = trim($reason);

        if ($direction === 'grant') {
            $tx = $this->credit(
                user: $target,
                amount: $amount,
                type: 'admin_grant',
                description: "Super Admin grant ({$amount} Bidcoins): {$cleanReason}",
                actor: $actor,
                meta: ['reason' => $cleanReason],
            );
        } else {
            $tx = $this->debit(
                user: $target,
                amount: $amount,
                type: 'admin_deduct',
                description: "Super Admin deduction ({$amount} Bidcoins): {$cleanReason}",
                actor: $actor,
                meta: ['reason' => $cleanReason],
            );
        }

        $this->audit->log(
            action: "bidcoin.admin_{$direction}",
            summary: "Super Admin {$direction}ed {$amount} Bidcoins for @".($target->username ?? $target->email),
            actor: $actor,
            auditable: $target,
            metadata: [
                'amount' => $amount,
                'balance_after' => $tx->balance_after,
                'reason' => $cleanReason,
            ],
        );

        return $tx;
    }

    /**
     * Idempotently refund Bidcoins spent on active bids when a contest is cancelled before award.
     */
    public function refundContestBids(Contest $contest, ?User $actor = null): int
    {
        if (! PlatformSetting::contestRules()['refund_bidcoins_on_cancel']) {
            return 0;
        }

        $bids = $contest->bids()
            ->whereIn('status', [ContestBidStatus::Submitted->value, ContestBidStatus::Shortlisted->value])
            ->where('bidcoins_spent', '>', 0)
            ->with('seller')
            ->get();

        $refundedCount = 0;

        foreach ($bids as $bid) {
            $alreadyRefunded = BidcoinTransaction::query()
                ->where('user_id', $bid->seller_id)
                ->where('type', 'contest_refund')
                ->where('reference_type', ContestBid::class)
                ->where('reference_id', $bid->id)
                ->exists();

            if ($alreadyRefunded) {
                continue;
            }

            $this->credit(
                user: $bid->seller,
                amount: $bid->bidcoins_spent,
                type: 'contest_refund',
                description: "Bidcoin refund — contest cancelled ({$contest->contest_number}): {$contest->title}",
                refType: ContestBid::class,
                refId: $bid->id,
                actor: $actor,
                meta: ['contest_id' => $contest->id],
            );

            $refundedCount++;
        }

        return $refundedCount;
    }

    /**
     * @return array{
     *     total_purchased_bidcoins: int,
     *     total_spent_bidcoins: int,
     *     total_refunded_bidcoins: int,
     *     total_admin_granted_bidcoins: int,
     *     circulating_bidcoins: int,
     *     pack_revenue_cents: int
     * }
     */
    public function economySummary(): array
    {
        $purchased = (int) BidcoinTransaction::query()
            ->where('type', 'pack_purchase')
            ->sum('delta');

        $spent = abs((int) BidcoinTransaction::query()
            ->whereIn('type', ['contest_bid', 'contest_bid_boost'])
            ->sum('delta'));

        $refunded = (int) BidcoinTransaction::query()
            ->whereIn('type', ['contest_refund', 'bid_withdrawal_refund'])
            ->sum('delta');

        $adminGranted = (int) BidcoinTransaction::query()
            ->whereIn('type', ['admin_grant', 'welcome_grant'])
            ->sum('delta');

        $circulating = (int) User::query()->sum('bidcoin_balance');

        $packRevenueCents = (int) BidcoinTransaction::query()
            ->where('type', 'pack_purchase')
            ->sum('amount_cents');

        return [
            'total_purchased_bidcoins' => $purchased,
            'total_spent_bidcoins' => $spent,
            'total_refunded_bidcoins' => $refunded,
            'total_admin_granted_bidcoins' => $adminGranted,
            'circulating_bidcoins' => $circulating,
            'pack_revenue_cents' => $packRevenueCents,
        ];
    }
}
