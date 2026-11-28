<?php

namespace App\Http\Controllers\Public;

use App\Enums\ContestBidStatus;
use App\Enums\ContestStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Contest;
use App\Models\ContestBid;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Presenters\ContestPresenter;
use App\Services\Cache\MarketplaceCacheService;
use App\Services\Contests\ContestScoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ContestController extends Controller
{
    public function index(Request $request, MarketplaceCacheService $cache): Response
    {
        $search = trim($request->string('q')->toString());
        $categorySlug = $request->string('category')->toString();
        $statusFilter = $request->string('status', 'open')->toString();
        $sort = $request->string('sort', 'competitive')->toString();

        $query = Contest::query()
            ->publiclyBrowseable()
            ->with(['category:id,name,slug', 'subcategory:id,name,slug', 'skills:id,name,slug', 'buyer:id,name,username,country_code', 'winnerUser:id,name,username']);

        if (in_array($statusFilter, [ContestStatus::Open->value, ContestStatus::Judging->value, ContestStatus::Awarded->value], true)) {
            $query->where('status', $statusFilter);
        }

        if ($categorySlug !== '') {
            $query->whereHas('category', fn ($q) => $q->where('slug', $categorySlug));
        }

        if ($search !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
            $query->where(function ($q) use ($like): void {
                $q->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('contest_number', 'like', $like);
            });
        }

        match ($sort) {
            'highest_prize' => $query->orderByDesc('is_featured')->orderByDesc('prize_cents')->latest('id'),
            'ending_soon' => $query->orderByDesc('is_featured')->orderBy('ends_at'),
            'newest' => $query->latest('id'),
            default => $query->orderByDesc('is_featured')->orderByDesc('highest_bidcoins')->orderByDesc('bids_count')->latest('id'),
        };

        $paginator = $query->paginate(12)->withQueryString();

        $categories = $cache->rememberTaxonomy('contests.categories.v1', function (): array {
            return Category::query()
                ->where('level', 1)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(['id', 'name', 'slug'])
                ->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug])
                ->values()
                ->all();
        });

        /** @var User|null $viewer */
        $viewer = $request->user();

        return Inertia::render('contests/index', [
            'contests' => collect($paginator->items())->map(fn (Contest $c) => ContestPresenter::card($c))->values(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'prev_url' => $paginator->previousPageUrl(),
                'next_url' => $paginator->nextPageUrl(),
            ],
            'categories' => $categories,
            'filters' => [
                'q' => $search,
                'category' => $categorySlug,
                'status' => $statusFilter,
                'sort' => $sort,
            ],
            'stats' => [
                'open_contests' => Contest::query()->where('status', ContestStatus::Open->value)->count(),
                'total_prize_pool_cents' => (int) Contest::query()->whereIn('status', [ContestStatus::Open->value, ContestStatus::Judging->value])->sum('prize_cents'),
                'total_bids' => (int) ContestBid::query()->whereIn('status', [ContestBidStatus::Submitted->value, ContestBidStatus::Shortlisted->value, ContestBidStatus::Winner->value])->count(),
                'viewer_bidcoin_balance' => $viewer ? $viewer->bidcoin_balance : 0,
            ],
        ]);
    }

    public function show(Request $request, Contest $contest, ContestScoringService $scoring): Response
    {
        Gate::authorize('view', $contest);

        $contest->load([
            'category:id,name,slug',
            'subcategory:id,name,slug',
            'skills:id,name,slug',
            'buyer:id,name,username,country_code',
            'winnerUser:id,name,username',
            'bids' => fn ($q) => $q->whereIn('status', [
                ContestBidStatus::Submitted->value,
                ContestBidStatus::Shortlisted->value,
                ContestBidStatus::Winner->value,
            ])->with(['seller:id,name,username,avatar_path,country_code,last_seen_at', 'seller.sellerProfile']),
        ]);

        /** @var User|null $viewer */
        $viewer = $request->user();
        $isOwner = $viewer !== null && $contest->buyer_id === $viewer->id && ! $viewer->isStaff();
        $canBid = $viewer !== null && Gate::forUser($viewer)->allows('bid', $contest);

        $leaderboard = ContestPresenter::rankedBids(
            contest: $contest,
            bids: $contest->bids,
            scoring: $scoring,
            includePrivateNotes: $isOwner,
            sort: $request->string('sort', 'top_bid')->toString(),
        );

        $viewerBidModel = $viewer
            ? $contest->bids()->where('seller_id', $viewer->id)->first()
            : null;

        $viewerBid = null;
        if ($viewerBidModel !== null) {
            $viewerBid = collect($leaderboard['items'])->firstWhere('id', $viewerBidModel->id) ?? [
                'id' => $viewerBidModel->id,
                'bidcoins_spent' => $viewerBidModel->bidcoins_spent,
                'boost_count' => $viewerBidModel->boost_count,
                'delivery_days' => $viewerBidModel->delivery_days,
                'pitch' => $viewerBidModel->pitch,
                'status' => $viewerBidModel->status->value,
                'status_label' => $viewerBidModel->status->label(),
                'bid_rank' => null,
                'application_rank' => null,
                'is_top_bid' => false,
                'is_top_application' => false,
            ];
        }

        $rules = PlatformSetting::contestRules();

        return Inertia::render('contests/show', [
            'contest' => [
                ...ContestPresenter::card($contest),
                'description' => $contest->description,
                'deliverables_summary' => $contest->deliverables_summary,
                'is_owner' => $isOwner,
                'can_bid' => $canBid,
                'recommended_top_bid' => max($contest->min_bidcoins, $contest->highest_bidcoins + 1),
            ],
            'leaderboard' => $leaderboard['items'],
            'topBid' => $leaderboard['top_bid'],
            'topApplication' => $leaderboard['top_application'],
            'viewerBid' => $viewerBid,
            'viewerBidcoinBalance' => $viewer ? $viewer->bidcoin_balance : 0,
            'refundPercentOnWithdraw' => $rules['refund_percent_on_withdraw'],
            'sort' => $request->string('sort', 'top_bid')->toString(),
        ]);
    }
}
