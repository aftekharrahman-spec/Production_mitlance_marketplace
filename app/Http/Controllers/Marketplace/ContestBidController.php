<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\ContestBidStatus;
use App\Http\Controllers\Controller;
use App\Models\Contest;
use App\Models\ContestBid;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\Contests\BidcoinService;
use App\Services\Contests\ContestScoringService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ContestBidController extends Controller
{
    public function sellerIndex(Request $request, ContestScoringService $scoring): Response
    {
        /** @var User $seller */
        $seller = $request->user();

        $bids = $seller->contestBids()
            ->with([
                'contest.category:id,name,slug',
                'contest.buyer:id,name,username',
                'contest.bids' => fn ($q) => $q->whereIn('status', [
                    ContestBidStatus::Submitted->value,
                    ContestBidStatus::Shortlisted->value,
                    ContestBidStatus::Winner->value,
                ])->with('seller.sellerProfile'),
            ])
            ->paginate(15);

        $items = collect($bids->items())->map(function (ContestBid $bid) use ($scoring): array {
            $contest = $bid->contest;
            $ranks = $scoring->rankMaps($contest->bids);

            return [
                'id' => $bid->id,
                'bidcoins_spent' => $bid->bidcoins_spent,
                'boost_count' => $bid->boost_count,
                'delivery_days' => $bid->delivery_days,
                'application_score' => round((float) $bid->application_score, 1),
                'buyer_rating' => $bid->buyer_rating,
                'status' => $bid->status->value,
                'status_label' => $bid->status->label(),
                'bid_rank' => $ranks['bid_ranks'][$bid->id] ?? null,
                'application_rank' => $ranks['app_ranks'][$bid->id] ?? null,
                'is_top_bid' => $ranks['top_bid_id'] === $bid->id,
                'is_top_application' => $ranks['top_application_id'] === $bid->id,
                'can_boost' => $contest->isAcceptingBidsNow() && $bid->status->canBeAwarded(),
                'can_withdraw' => $contest->isAcceptingBidsNow() && $bid->status->canBeAwarded(),
                'created_at' => $bid->created_at?->toIso8601String(),
                'contest' => [
                    'id' => $contest->id,
                    'contest_number' => $contest->contest_number,
                    'title' => $contest->title,
                    'slug' => $contest->slug,
                    'prize_cents' => $contest->prize_cents,
                    'highest_bidcoins' => $contest->highest_bidcoins,
                    'bids_count' => $contest->bids_count,
                    'status' => $contest->status->value,
                    'status_label' => $contest->status->label(),
                    'category_name' => $contest->category->name,
                    'ends_at' => $contest->ends_at->toIso8601String(),
                ],
            ];
        })->values();

        return Inertia::render('seller/contests', [
            'bidcoinBalance' => $seller->bidcoin_balance,
            'bids' => $items,
            'stats' => [
                'total_bids' => $seller->contestBids()->count(),
                'active_bids' => $seller->contestBids()->whereIn('status', [ContestBidStatus::Submitted->value, ContestBidStatus::Shortlisted->value])->count(),
                'wins' => $seller->contestBids()->where('status', ContestBidStatus::Winner->value)->count(),
                'total_bidcoins_spent' => (int) $seller->contestBids()->sum('bidcoins_spent'),
            ],
            'pagination' => [
                'current_page' => $bids->currentPage(),
                'last_page' => $bids->lastPage(),
                'total' => $bids->total(),
                'prev_url' => $bids->previousPageUrl(),
                'next_url' => $bids->nextPageUrl(),
            ],
        ]);
    }

    public function store(
        Request $request,
        Contest $contest,
        BidcoinService $bidcoins,
        ContestScoringService $scoring,
    ): RedirectResponse {
        Gate::authorize('bid', $contest);

        /** @var User $seller */
        $seller = $request->user();

        if ($contest->bids()->where('seller_id', $seller->id)->exists()) {
            return back()->with('error', __('You already submitted a bid on this contest. Use Boost Bid to add more Bidcoins.'));
        }

        $data = $request->validate([
            'bidcoins' => ['required', 'integer', "min:{$contest->min_bidcoins}", 'max:50000'],
            'delivery_days' => ['required', 'integer', 'min:1', 'max:180'],
            'proposed_price_dollars' => ['nullable', 'integer', 'min:5', 'max:200000'],
            'pitch' => ['required', 'string', 'min:30', 'max:4000'],
            'deliverable_highlights' => ['nullable', 'string', 'max:1500'],
            'portfolio_url' => ['nullable', 'url', 'max:255'],
        ]);

        $bidcoinsAmount = (int) $data['bidcoins'];

        $bid = DB::transaction(function () use ($contest, $seller, $data, $bidcoinsAmount, $bidcoins, $scoring): ContestBid {
            /** @var ContestBid $created */
            $created = ContestBid::query()->create([
                'contest_id' => $contest->id,
                'seller_id' => $seller->id,
                'bidcoins_spent' => $bidcoinsAmount,
                'boost_count' => 0,
                'proposed_price_cents' => ! empty($data['proposed_price_dollars']) ? (int) $data['proposed_price_dollars'] * 100 : null,
                'delivery_days' => (int) $data['delivery_days'],
                'pitch' => trim((string) $data['pitch']),
                'deliverable_highlights' => ! empty($data['deliverable_highlights']) ? trim((string) $data['deliverable_highlights']) : null,
                'portfolio_url' => ! empty($data['portfolio_url']) ? trim((string) $data['portfolio_url']) : null,
                'status' => ContestBidStatus::Submitted,
            ]);

            $bidcoins->debit(
                user: $seller,
                amount: $bidcoinsAmount,
                type: 'contest_bid',
                description: "Bid {$bidcoinsAmount} Bidcoins on {$contest->contest_number}: {$contest->title}",
                refType: ContestBid::class,
                refId: $created->id,
                meta: ['contest_id' => $contest->id],
            );

            $scoring->recomputeContest($contest);

            return $created;
        });

        $contest->buyer->notify(new MarketplaceAlert(
            category: 'orders',
            title: "New {$bidcoinsAmount}-Bidcoin application on {$contest->contest_number}",
            body: "@{$seller->username} placed a {$bidcoinsAmount} Bidcoin bid on \"{$contest->title}\". Inspect your Top Bid & Top Application leaderboard.",
            actionUrl: route('contests.mine.show', $contest, false),
            actionLabel: 'Open Contest Dashboard',
            meta: ['contest_id' => $contest->id, 'bid_id' => $bid->id],
        ));

        return back()->with('success', __('Bid submitted using :n Bidcoins! Your leaderboard rank is live.', ['n' => $bidcoinsAmount]));
    }

    public function boost(
        Request $request,
        Contest $contest,
        ContestBid $bid,
        BidcoinService $bidcoins,
        ContestScoringService $scoring,
    ): RedirectResponse {
        /** @var User $seller */
        $seller = $request->user();
        abort_unless($bid->contest_id === $contest->id && $bid->seller_id === $seller->id && ! $seller->isStaff(), 403);

        if (! $contest->isAcceptingBidsNow() || ! $bid->status->canBeAwarded()) {
            return back()->with('error', __('This bid can no longer be boosted.'));
        }

        $data = $request->validate([
            'extra_bidcoins' => ['required', 'integer', 'min:1', 'max:50000'],
        ]);

        $extra = (int) $data['extra_bidcoins'];

        DB::transaction(function () use ($contest, $bid, $seller, $extra, $bidcoins, $scoring): void {
            /** @var ContestBid $locked */
            $locked = ContestBid::query()->whereKey($bid->id)->lockForUpdate()->firstOrFail();

            $bidcoins->debit(
                user: $seller,
                amount: $extra,
                type: 'contest_bid_boost',
                description: "Boosted bid by +{$extra} Bidcoins on {$contest->contest_number}: {$contest->title}",
                refType: ContestBid::class,
                refId: $locked->id,
                meta: ['contest_id' => $contest->id, 'previous_bidcoins' => $locked->bidcoins_spent],
            );

            $locked->forceFill([
                'bidcoins_spent' => $locked->bidcoins_spent + $extra,
                'boost_count' => $locked->boost_count + 1,
            ])->save();

            $scoring->recomputeContest($contest);
        });

        return back()->with('success', __('Bid boosted by +:n Bidcoins! Leaderboard updated.', ['n' => $extra]));
    }

    public function withdraw(
        Request $request,
        Contest $contest,
        ContestBid $bid,
        BidcoinService $bidcoins,
        ContestScoringService $scoring,
    ): RedirectResponse {
        /** @var User $seller */
        $seller = $request->user();
        abort_unless($bid->contest_id === $contest->id && $bid->seller_id === $seller->id && ! $seller->isStaff(), 403);

        if (! $contest->isAcceptingBidsNow() || ! $bid->status->canBeAwarded()) {
            return back()->with('error', __('This bid can no longer be withdrawn.'));
        }

        $refundPercent = PlatformSetting::contestRules()['refund_percent_on_withdraw'];
        $refundAmount = (int) floor($bid->bidcoins_spent * ($refundPercent / 100));

        DB::transaction(function () use ($contest, $bid, $seller, $refundAmount, $bidcoins, $scoring): void {
            $bid->forceFill([
                'status' => ContestBidStatus::Withdrawn,
                'withdrawn_at' => CarbonImmutable::now(),
            ])->save();

            if ($refundAmount > 0) {
                $bidcoins->credit(
                    user: $seller,
                    amount: $refundAmount,
                    type: 'bid_withdrawal_refund',
                    description: "Partial Bidcoin refund ({$refundAmount}) on withdrawn bid for {$contest->contest_number}",
                    refType: ContestBid::class,
                    refId: $bid->id,
                    meta: ['contest_id' => $contest->id],
                );
            }

            $scoring->recomputeContest($contest);
        });

        return back()->with('success', $refundAmount > 0
            ? __('Bid withdrawn and :n Bidcoins refunded to your wallet.', ['n' => $refundAmount])
            : __('Bid withdrawn from contest.'));
    }
}
