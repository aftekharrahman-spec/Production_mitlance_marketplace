<?php

namespace App\Http\Controllers\Public;

use App\Contracts\GigSearchEngineInterface;
use App\Enums\GigStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigTag;
use App\Models\ProjectJob;
use App\Models\SellerProfile;
use App\Models\User;
use App\Presenters\GigCardPresenter;
use App\Presenters\JobPresenter;
use App\Services\Cache\MarketplaceCacheService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(
        Request $request,
        GigSearchEngineInterface $search,
        MarketplaceCacheService $cache,
    ): Response {
        $viewer = $request->user();

        /** @var array<string, mixed> $snapshot */
        $snapshot = $cache->rememberHome('landing.v1', function () use ($search): array {
            $categories = Category::query()
                ->where('level', 1)
                ->where('is_active', true)
                ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
                ->orderBy('sort_order')
                ->get();

            $gigCountsByCategory = Gig::query()
                ->active()
                ->whereNotNull('category_id')
                ->selectRaw('category_id, COUNT(*) as total')
                ->groupBy('category_id')
                ->pluck('total', 'category_id');

            $trending = $search->search(['sort' => 'recommended'], 6);

            $popularTags = GigTag::query()
                ->selectRaw('tag, COUNT(*) as total')
                ->groupBy('tag')
                ->orderByDesc('total')
                ->limit(5)
                ->pluck('tag')
                ->all();

            if ($popularTags === []) {
                $popularTags = ['Laravel SaaS', 'Logo Design', 'AI Agents', 'Figma UI/UX', 'Technical SEO'];
            }

            $topSellers = SellerProfile::query()
                ->whereHas('user', fn ($q) => $q->where('status', 'active')->where('is_staff', false))
                ->with(['user:id,name,username,avatar_path,country_code,headline,last_seen_at', 'skills:id,name'])
                ->orderByDesc('is_pro_verified')
                ->orderByDesc('rating_avg')
                ->orderByDesc('completed_orders_count')
                ->limit(4)
                ->get()
                ->map(function (SellerProfile $profile): array {
                    $u = $profile->user;

                    return [
                        'id' => $u->id,
                        'name' => $profile->display_name ?: $u->name,
                        'username' => $u->username,
                        'avatar' => $u->avatar,
                        'country_code' => $u->country_code,
                        'is_online' => $u->isOnline(),
                        'level' => $profile->level->label(),
                        'is_pro_verified' => (bool) $profile->is_pro_verified,
                        'tagline' => $profile->tagline ?: ($u->headline ?: 'Verified Marketplace Specialist'),
                        'rating_avg' => $profile->rating_avg !== null ? round((float) $profile->rating_avg, 2) : 5.0,
                        'reviews_count' => (int) $profile->reviews_count,
                        'completed_orders_count' => (int) $profile->completed_orders_count,
                        'skills' => $profile->skills->pluck('name')->take(4)->values()->all(),
                    ];
                })
                ->values()
                ->all();

            $activeGigsCount = Gig::query()->where('status', GigStatus::Active->value)->count();
            $activeSellersCount = SellerProfile::query()->count();

            $livePulseItems = [
                "LIVE PULSE · {$activeGigsCount}+ Escrow-Protected Services & {$activeSellersCount}+ Verified Global Specialists Active Now",
                'ESCROW LEDGER · 100% Double-Entry Zero-Sum Financial Protection on Every Gig & Milestone Contract',
                "RANKING ENGINE · Mitlance's Choice 6-Pillar Bayesian Algorithm Rewards On-Time Delivery & Quality",
                'EXPRESS DELIVERY · 24-Hour Turnaround Available Across AI Agents, SaaS Engineering & Brand Design',
                'GLOBAL SETTLEMENT · Multi-Currency Pricing (USD, EUR, GBP, BDT, AED) with Instant Sandbox & Stripe Checkout',
            ];

            return [
                'categories' => $categories->map(fn (Category $cat) => [
                    'id' => $cat->id,
                    'name' => $cat->name,
                    'slug' => $cat->slug,
                    'icon' => $cat->icon,
                    'description' => $cat->description,
                    'gigs_count' => (int) ($gigCountsByCategory[$cat->id] ?? 0),
                    'subcategories' => $cat->children->map(fn (Category $sub) => [
                        'id' => $sub->id,
                        'name' => $sub->name,
                        'slug' => $sub->slug,
                    ])->values()->all(),
                ])->values()->all(),
                'featuredGigs' => GigCardPresenter::collection($trending->items(), null),
                'featuredJobs' => ProjectJob::query()
                    ->publiclyBrowseable()
                    ->with(['category:id,name,slug', 'subcategory:id,name,slug', 'skills:id,name,slug', 'buyer:id,name,username,country_code'])
                    ->latest('id')
                    ->limit(3)
                    ->get()
                    ->map(fn (ProjectJob $job) => JobPresenter::card($job))
                    ->values()
                    ->all(),
                'topSellers' => $topSellers,
                'livePulseItems' => $livePulseItems,
                'popularTags' => $popularTags,
                'platformStats' => [
                    'activeGigs' => $activeGigsCount,
                    'activeSellers' => $activeSellersCount,
                    'countries' => max(1, (int) User::marketplaceMembers()->whereNotNull('country_code')->distinct('country_code')->count('country_code')),
                    'categories' => $categories->count(),
                ],
            ];
        });

        /** @var list<array<string, mixed>> $featuredGigs */
        $featuredGigs = $snapshot['featuredGigs'];
        if ($viewer !== null && ! $viewer->isStaff() && $featuredGigs !== []) {
            $gigIds = array_column($featuredGigs, 'id');
            $savedIds = $viewer->savedGigs()->whereIn('gigs.id', $gigIds)->pluck('gigs.id')->flip()->all();
            $featuredGigs = array_map(
                static fn (array $gig): array => [...$gig, 'is_saved' => isset($savedIds[$gig['id']])],
                $featuredGigs,
            );
        }

        return Inertia::render('welcome', [
            'categories' => $snapshot['categories'],
            'featuredGigs' => $featuredGigs,
            'featuredJobs' => $snapshot['featuredJobs'],
            'topSellers' => $snapshot['topSellers'],
            'livePulseItems' => $snapshot['livePulseItems'],
            'popularTags' => $snapshot['popularTags'],
            'platformStats' => $snapshot['platformStats'],
        ]);
    }
}
