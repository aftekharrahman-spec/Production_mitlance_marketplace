<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContestBidStatus;
use App\Enums\ContestStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Contest;
use App\Models\ContestBid;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Presenters\ContestPresenter;
use App\Services\AuditLogger;
use App\Services\Contests\BidcoinService;
use App\Services\Contests\ContestScoringService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ContestModerationController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContestsView->value), 403);

        $panel = $request->routeIs('support.*') ? 'support' : 'admin';
        $statusFilter = $request->string('status', 'all')->toString();
        $search = trim($request->string('q')->toString());
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';

        $counts = Contest::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $contests = Contest::query()
            ->when(
                in_array($statusFilter, array_map(fn (ContestStatus $s) => $s->value, ContestStatus::cases()), true),
                fn ($q) => $q->where('status', $statusFilter),
            )
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($like): void {
                $sub->where('title', 'like', $like)
                    ->orWhere('contest_number', 'like', $like)
                    ->orWhere('slug', 'like', $like);
            }))
            ->with(['buyer:id,name,username,email,country_code', 'category:id,name,slug', 'subcategory:id,name,slug', 'winnerUser:id,name,username'])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('admin/contests/index', [
            'panel' => $panel,
            'canModerate' => $actor->can(Permission::ContestsModerate->value),
            'canManageBidcoins' => $actor->can(Permission::BidcoinsManage->value),
            'filters' => [
                'status' => $statusFilter,
                'q' => $search,
            ],
            'counts' => [
                'all' => (int) $counts->sum(),
                'open' => (int) ($counts[ContestStatus::Open->value] ?? 0),
                'judging' => (int) ($counts[ContestStatus::Judging->value] ?? 0),
                'awarded' => (int) ($counts[ContestStatus::Awarded->value] ?? 0),
                'closed' => (int) ($counts[ContestStatus::Closed->value] ?? 0),
                'cancelled' => (int) ($counts[ContestStatus::Cancelled->value] ?? 0),
            ],
            'kpis' => [
                'total_prize_cents' => (int) Contest::query()->sum('prize_cents'),
                'total_bidcoins_staked' => (int) Contest::query()->sum('total_bidcoins_staked'),
                'total_bids' => (int) ContestBid::query()->count(),
                'awarded_contests' => (int) ($counts[ContestStatus::Awarded->value] ?? 0),
            ],
            'contests' => collect($contests->items())->map(fn (Contest $c) => [
                ...ContestPresenter::card($c),
                'buyer_email' => $c->buyer->email,
                'moderation_note' => $c->moderation_note,
            ])->values(),
            'pagination' => [
                'current_page' => $contests->currentPage(),
                'last_page' => $contests->lastPage(),
                'total' => $contests->total(),
                'prev_url' => $contests->previousPageUrl(),
                'next_url' => $contests->nextPageUrl(),
            ],
        ]);
    }

    public function show(Request $request, Contest $contest, ContestScoringService $scoring): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContestsView->value), 403);

        $panel = $request->routeIs('support.*') ? 'support' : 'admin';

        $contest->load([
            'buyer:id,name,username,email,country_code',
            'category:id,name,slug',
            'subcategory:id,name,slug',
            'skills:id,name,slug',
            'winnerUser:id,name,username,email',
            'bids' => fn ($q) => $q->with([
                'seller:id,name,username,email,avatar_path,country_code,last_seen_at,bidcoin_balance',
                'seller.sellerProfile',
            ]),
        ]);

        $ranked = ContestPresenter::rankedBids(
            contest: $contest,
            bids: $contest->bids,
            scoring: $scoring,
            includePrivateNotes: true,
            sort: $request->string('sort', 'top_bid')->toString(),
        );

        return Inertia::render('admin/contests/show', [
            'panel' => $panel,
            'canModerate' => $actor->can(Permission::ContestsModerate->value),
            'contest' => [
                ...ContestPresenter::card($contest),
                'description' => $contest->description,
                'deliverables_summary' => $contest->deliverables_summary,
                'buyer_email' => $contest->buyer->email,
                'moderation_note' => $contest->moderation_note,
            ],
            'bids' => $ranked['items'],
            'topBid' => $ranked['top_bid'],
            'topApplication' => $ranked['top_application'],
            'sort' => $request->string('sort', 'top_bid')->toString(),
        ]);
    }

    public function moderate(
        Request $request,
        Contest $contest,
        BidcoinService $bidcoins,
        AuditLogger $audit,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContestsModerate->value), 403);

        $data = $request->validate([
            'action' => ['required', Rule::in(['feature', 'unfeature', 'cancel', 'close', 'reopen'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $actionName = (string) $data['action'];
        $reason = ! empty($data['reason']) ? trim((string) $data['reason']) : null;
        $previous = $contest->status->value;
        $refunded = 0;

        if ($actionName === 'feature' || $actionName === 'unfeature') {
            $contest->forceFill([
                'is_featured' => $actionName === 'feature',
                'moderation_note' => $reason ?? $contest->moderation_note,
            ])->save();
        } elseif ($actionName === 'reopen') {
            if ($contest->status === ContestStatus::Awarded) {
                return back()->with('error', __('Awarded contests cannot be reopened.'));
            }
            $contest->forceFill([
                'status' => ContestStatus::Open,
                'closed_at' => null,
                'ends_at' => $contest->ends_at->isPast() ? CarbonImmutable::now()->addDays(5) : $contest->ends_at,
                'moderation_note' => $reason,
            ])->save();
        } else {
            if ($contest->status === ContestStatus::Awarded) {
                return back()->with('error', __('Awarded contests cannot be cancelled or closed.'));
            }
            $nextStatus = $actionName === 'cancel' ? ContestStatus::Cancelled : ContestStatus::Closed;

            $refunded = DB::transaction(function () use ($contest, $nextStatus, $reason, $bidcoins, $actor): int {
                $contest->forceFill([
                    'status' => $nextStatus,
                    'closed_at' => CarbonImmutable::now(),
                    'moderation_note' => $reason,
                ])->save();

                return $nextStatus === ContestStatus::Cancelled
                    ? $bidcoins->refundContestBids($contest, $actor)
                    : 0;
            });

            $contest->buyer->notify(new MarketplaceAlert(
                category: 'orders',
                title: "Contest {$nextStatus->label()}: {$contest->contest_number}",
                body: $reason
                    ? "Platform moderation updated your contest \"{$contest->title}\": {$reason}"
                    : "Platform moderation marked your contest \"{$contest->title}\" as {$nextStatus->label()}.",
                actionUrl: route('contests.mine.show', $contest, false),
                actionLabel: 'View Contest',
                meta: ['contest_id' => $contest->id],
            ));
        }

        $audit->log(
            action: "contest.moderate_{$actionName}",
            summary: "Moderated contest {$contest->contest_number}: {$actionName}",
            actor: $actor,
            auditable: $contest,
            metadata: [
                'from' => $previous,
                'to' => $contest->status->value,
                'reason' => $reason,
                'refunded_bidders' => $refunded,
            ],
        );

        return back()->with('success', __('Contest moderation updated (:action).', ['action' => $actionName]));
    }

    public function disqualifyBid(
        Request $request,
        Contest $contest,
        ContestBid $bid,
        BidcoinService $bidcoins,
        ContestScoringService $scoring,
        AuditLogger $audit,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContestsModerate->value), 403);
        abort_unless($bid->contest_id === $contest->id, 404);

        if ($bid->status === ContestBidStatus::Winner) {
            return back()->with('error', __('An already-awarded winning bid cannot be disqualified here.'));
        }

        $data = $request->validate([
            'refund' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $shouldRefund = (bool) ($data['refund'] ?? false);
        $reason = trim((string) $data['reason']);

        DB::transaction(function () use ($contest, $bid, $shouldRefund, $reason, $bidcoins, $scoring, $audit, $actor): void {
            $bid->forceFill(['status' => ContestBidStatus::Disqualified])->save();

            if ($shouldRefund && $bid->bidcoins_spent > 0) {
                $bidcoins->credit(
                    user: $bid->seller,
                    amount: $bid->bidcoins_spent,
                    type: 'contest_refund',
                    description: "Admin refund for disqualified bid on {$contest->contest_number}: {$reason}",
                    refType: ContestBid::class,
                    refId: $bid->id,
                    actor: $actor,
                    meta: ['contest_id' => $contest->id],
                );
            }

            $scoring->recomputeContest($contest);

            $audit->log(
                action: 'contest.bid_disqualified',
                summary: "Disqualified bid #{$bid->id} on contest {$contest->contest_number}",
                actor: $actor,
                auditable: $bid,
                metadata: [
                    'contest_id' => $contest->id,
                    'seller_id' => $bid->seller_id,
                    'refunded' => $shouldRefund,
                    'reason' => $reason,
                ],
            );
        });

        $bid->seller->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Contest bid disqualified ({$contest->contest_number})",
            body: "Moderation removed your bid on \"{$contest->title}\": {$reason}",
            actionUrl: route('seller.contests.index', absolute: false),
            actionLabel: 'View My Contest Bids',
            meta: ['contest_id' => $contest->id, 'bid_id' => $bid->id],
        ));

        return back()->with('success', __('Bid disqualified and contest leaderboard recalculated.'));
    }
}
