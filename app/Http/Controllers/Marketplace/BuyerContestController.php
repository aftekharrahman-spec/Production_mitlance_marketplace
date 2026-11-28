<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Contests\AwardContestWinnerAction;
use App\Enums\ContestBidStatus;
use App\Enums\ContestStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Contest;
use App\Models\ContestBid;
use App\Models\PlatformSetting;
use App\Models\Skill;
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
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BuyerContestController extends Controller
{
    public function mine(Request $request): Response
    {
        /** @var User $buyer */
        $buyer = $request->user();

        $contests = $buyer->postedContests()
            ->with(['category:id,name,slug', 'subcategory:id,name,slug', 'skills:id,name,slug', 'buyer:id,name,username,country_code', 'winnerUser:id,name,username'])
            ->paginate(12);

        $summary = [
            'total_contests' => $buyer->postedContests()->count(),
            'open_contests' => $buyer->postedContests()->whereIn('status', [ContestStatus::Open->value, ContestStatus::Judging->value])->count(),
            'total_bids_received' => (int) $buyer->postedContests()->sum('bids_count'),
            'total_bidcoins_attracted' => (int) $buyer->postedContests()->sum('total_bidcoins_staked'),
        ];

        return Inertia::render('contests/mine', [
            'contests' => collect($contests->items())->map(fn (Contest $c) => ContestPresenter::card($c))->values(),
            'summary' => $summary,
            'pagination' => [
                'current_page' => $contests->currentPage(),
                'last_page' => $contests->lastPage(),
                'total' => $contests->total(),
                'prev_url' => $contests->previousPageUrl(),
                'next_url' => $contests->nextPageUrl(),
            ],
        ]);
    }

    public function create(): Response
    {
        $categories = Category::query()
            ->where('level', 1)
            ->where('is_active', true)
            ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        $rules = PlatformSetting::contestRules();

        return Inertia::render('contests/create', [
            'categories' => $categories->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'subcategories' => $c->children->map(fn (Category $s) => ['id' => $s->id, 'name' => $s->name])->values(),
            ])->values(),
            'skills' => Skill::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'category_id']),
            'rules' => $rules,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rules = PlatformSetting::contestRules();
        if (! $rules['contests_enabled']) {
            return back()->with('error', __('Launching new contests is currently paused by platform administration.'));
        }

        $minPrizeDollars = max(5, (int) ceil($rules['min_prize_cents'] / 100));
        $maxPrizeDollars = max($minPrizeDollars, (int) floor($rules['max_prize_cents'] / 100));

        $data = $request->validate([
            'title' => ['required', 'string', 'min:10', 'max:160'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['required', 'string', 'min:40', 'max:5000'],
            'deliverables_summary' => ['nullable', 'string', 'max:1500'],
            'prize_dollars' => ['required', 'integer', "min:{$minPrizeDollars}", "max:{$maxPrizeDollars}"],
            'min_bidcoins' => ['required', 'integer', 'min:1', 'max:500'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:'.$rules['max_duration_days']],
            'is_guaranteed' => ['sometimes', 'boolean'],
            'skill_ids' => ['required', 'array', 'min:1', 'max:8'],
            'skill_ids.*' => ['integer', 'exists:skills,id'],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();
        $now = CarbonImmutable::now();

        $contest = DB::transaction(function () use ($buyer, $data, $now): Contest {
            /** @var Contest $created */
            $created = Contest::query()->create([
                'contest_number' => Contest::generateContestNumber(),
                'buyer_id' => $buyer->id,
                'category_id' => (int) $data['category_id'],
                'subcategory_id' => ! empty($data['subcategory_id']) ? (int) $data['subcategory_id'] : null,
                'title' => trim((string) $data['title']),
                'slug' => Contest::generateSlug((string) $data['title']),
                'description' => trim((string) $data['description']),
                'deliverables_summary' => ! empty($data['deliverables_summary']) ? trim((string) $data['deliverables_summary']) : null,
                'prize_cents' => (int) $data['prize_dollars'] * 100,
                'currency' => 'USD',
                'min_bidcoins' => (int) $data['min_bidcoins'],
                'is_guaranteed' => (bool) ($data['is_guaranteed'] ?? false),
                'starts_at' => $now,
                'ends_at' => $now->addDays((int) $data['duration_days']),
            ]);

            $created->skills()->sync(array_values(array_unique(array_map('intval', $data['skill_ids']))));

            return $created;
        });

        return redirect()
            ->route('contests.mine.show', $contest)
            ->with('success', __('Contest :num launched live! Sellers can now bid with Bidcoins.', ['num' => $contest->contest_number]));
    }

    public function manage(Request $request, Contest $contest, ContestScoringService $scoring): Response
    {
        Gate::authorize('manage', $contest);

        $contest->load([
            'category:id,name,slug',
            'subcategory:id,name,slug',
            'skills:id,name,slug',
            'buyer:id,name,username,country_code',
            'winnerUser:id,name,username',
            'bids' => fn ($q) => $q->with([
                'seller:id,name,username,avatar_path,country_code,last_seen_at',
                'seller.sellerProfile',
            ]),
        ]);

        $sort = $request->string('sort', 'top_bid')->toString();
        $statusFilter = $request->string('status', 'all')->toString();

        $ranked = ContestPresenter::rankedBids(
            contest: $contest,
            bids: $contest->bids,
            scoring: $scoring,
            includePrivateNotes: true,
            sort: $sort,
        );

        $filteredItems = $statusFilter === 'all'
            ? $ranked['items']
            : array_values(array_filter(
                $ranked['items'],
                static fn (array $item): bool => $item['status'] === $statusFilter,
            ));

        return Inertia::render('contests/manage', [
            'contest' => [
                ...ContestPresenter::card($contest),
                'description' => $contest->description,
                'deliverables_summary' => $contest->deliverables_summary,
                'can_award' => $contest->status->canAwardWinner(),
                'can_cancel' => in_array($contest->status, [ContestStatus::Open, ContestStatus::Judging], true),
                'commission_percent' => PlatformSetting::contestRules()['contest_commission_percent'],
            ],
            'bids' => $filteredItems,
            'topBid' => $ranked['top_bid'],
            'topApplication' => $ranked['top_application'],
            'filters' => [
                'sort' => $sort,
                'status' => $statusFilter,
            ],
        ]);
    }

    public function reviewBid(
        Request $request,
        Contest $contest,
        ContestBid $bid,
        ContestScoringService $scoring,
    ): RedirectResponse {
        Gate::authorize('manage', $contest);
        abort_unless($bid->contest_id === $contest->id, 404);

        if (! $contest->status->canAwardWinner()) {
            return back()->with('error', __('Bids can no longer be updated on a finalized contest.'));
        }

        if (in_array($bid->status, [ContestBidStatus::Winner, ContestBidStatus::Withdrawn, ContestBidStatus::Disqualified], true)) {
            return back()->with('error', __('This bid status cannot be changed.'));
        }

        $data = $request->validate([
            'status' => ['nullable', Rule::in([ContestBidStatus::Submitted->value, ContestBidStatus::Shortlisted->value, ContestBidStatus::Declined->value])],
            'buyer_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'buyer_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $updates = [];
        if (array_key_exists('status', $data) && $data['status'] !== null) {
            $updates['status'] = ContestBidStatus::from((string) $data['status']);
        }
        if (array_key_exists('buyer_rating', $data)) {
            $updates['buyer_rating'] = $data['buyer_rating'] !== null ? (int) $data['buyer_rating'] : null;
        }
        if (array_key_exists('buyer_note', $data)) {
            $updates['buyer_note'] = $data['buyer_note'] !== null ? trim((string) $data['buyer_note']) : null;
        }

        if ($updates !== []) {
            $bid->forceFill($updates)->save();
            $scoring->recomputeContest($contest);

            if (($updates['status'] ?? null) === ContestBidStatus::Shortlisted) {
                $bid->seller->notify(new MarketplaceAlert(
                    category: 'orders',
                    title: "Your bid was shortlisted on {$contest->contest_number}!",
                    body: "The buyer shortlisted your application on \"{$contest->title}\". Consider boosting your Bidcoins if needed to hold Top Bid.",
                    actionUrl: route('contests.show', $contest->slug, false),
                    actionLabel: 'View Contest',
                    meta: ['contest_id' => $contest->id, 'bid_id' => $bid->id],
                ));
            }
        }

        return back()->with('success', __('Application evaluation saved and rankings refreshed.'));
    }

    public function award(
        Request $request,
        Contest $contest,
        ContestBid $bid,
        AwardContestWinnerAction $awardAction,
    ): RedirectResponse {
        Gate::authorize('manage', $contest);

        /** @var User $buyer */
        $buyer = $request->user();
        $awardAction->execute($contest, $bid, $buyer);

        return back()->with('success', __('Winner awarded! Prize payout captured in escrow and released to winner clearance.'));
    }

    public function cancel(
        Request $request,
        Contest $contest,
        BidcoinService $bidcoins,
        AuditLogger $audit,
    ): RedirectResponse {
        Gate::authorize('manage', $contest);

        if (! in_array($contest->status, [ContestStatus::Open, ContestStatus::Judging], true)) {
            return back()->with('error', __('Only open or judging contests can be cancelled.'));
        }

        /** @var User $buyer */
        $buyer = $request->user();

        $refundedCount = DB::transaction(function () use ($contest, $bidcoins, $buyer, $audit): int {
            $contest->forceFill([
                'status' => ContestStatus::Cancelled,
                'closed_at' => CarbonImmutable::now(),
            ])->save();

            $refunded = $bidcoins->refundContestBids($contest, $buyer);

            $audit->log(
                action: 'contest.cancelled_by_buyer',
                summary: "Buyer cancelled contest {$contest->contest_number} (refunded {$refunded} bidder(s))",
                actor: $buyer,
                auditable: $contest,
                metadata: ['refunded_bidders' => $refunded],
            );

            return $refunded;
        });

        return back()->with('success', __('Contest cancelled. Bidcoins refunded to :n bidder(s).', ['n' => $refundedCount]));
    }
}
