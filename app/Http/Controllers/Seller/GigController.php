<?php

namespace App\Http\Controllers\Seller;

use App\Enums\GigMediaType;
use App\Enums\GigStatus;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Gig;
use App\Models\GigMedia;
use App\Models\GigPackage;
use App\Models\Order;
use App\Models\Review;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\Ranking\GigRankingService;
use App\Services\Ranking\GigTelemetryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GigController extends Controller
{
    public function index(Request $request, GigTelemetryService $telemetry, GigRankingService $rankingService): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorize('viewAny', Gig::class);

        $statusFilter = $request->string('status')->toString();
        $rangeDays = (int) $request->integer('range', 30);
        if (! in_array($rangeDays, [7, 30, 90], true)) {
            $rangeDays = 30;
        }

        $allGigs = $user->gigs()
            ->with([
                'seller.sellerProfile',
                'category:id,name',
                'subcategory:id,name',
                'packages',
                'faqs',
                'tags',
                'requirements',
                'media' => fn ($q) => $q->orderBy('sort_order'),
            ])
            ->latest('updated_at')
            ->get()
            ->map(function (Gig $gig) use ($telemetry, $rankingService): Gig {
                $telemetry->ensureHistoricalBackfill($gig);
                if ($gig->ranking_breakdown === null) {
                    return $rankingService->recomputeGig($gig);
                }

                return $gig;
            });

        $counts = [
            'all' => $allGigs->count(),
            'active' => $allGigs->where('status', GigStatus::Active)->count(),
            'draft' => $allGigs->where('status', GigStatus::Draft)->count(),
            'pending_review' => $allGigs->where('status', GigStatus::PendingReview)->count(),
            'paused' => $allGigs->where('status', GigStatus::Paused)->count(),
            'requires_modification' => $allGigs->where('status', GigStatus::RequiresModification)->count(),
            'rejected' => $allGigs->where('status', GigStatus::Rejected)->count(),
        ];

        $filtered = $statusFilter && isset($counts[$statusFilter]) && $statusFilter !== 'all'
            ? $allGigs->filter(fn (Gig $g) => $g->status->value === $statusFilter)->values()
            : $allGigs;

        $usedSlots = $allGigs->filter(fn (Gig $g) => $g->status->countsTowardLimit())->count();
        $maxSlots = $user->sellerLevel()->maxActiveGigs();

        $gigIds = $allGigs->pluck('id')->all();
        $activeStatusValues = array_map(fn (OrderStatus $s) => $s->value, OrderStatus::activeValues());

        $ordersByGig = $gigIds !== []
            ? Order::query()
                ->whereIn('gig_id', $gigIds)
                ->selectRaw('gig_id,
                    SUM(CASE WHEN status IN (?,?,?,?) THEN 1 ELSE 0 END) as active_queue,
                    SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_cnt,
                    SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled_cnt,
                    COALESCE(SUM(CASE WHEN status NOT IN (?,?) THEN seller_net_cents ELSE 0 END), 0) as net_revenue_cents', [
                    ...$activeStatusValues,
                    OrderStatus::Completed->value,
                    OrderStatus::Cancelled->value,
                    OrderStatus::PendingPayment->value,
                    OrderStatus::Cancelled->value,
                ])
                ->groupBy('gig_id')
                ->get()
                ->keyBy('gig_id')
            : collect();

        $portfolioSeries = $telemetry->buildTimeSeries($gigIds, $rangeDays);

        $totalImpressions = (int) $allGigs->sum('impressions_count');
        $totalClicks = (int) $allGigs->sum('clicks_count');
        $totalOrders = (int) $allGigs->sum('orders_count');
        $totalSaves = (int) $allGigs->sum('saves_count');
        $totalActiveQueue = 0;
        $totalRevenueCents = 0;

        $mappedGigs = $filtered->map(function (Gig $gig) use ($ordersByGig, $telemetry, &$totalActiveQueue, &$totalRevenueCents) {
            /** @var GigMedia|null $cover */
            $cover = $gig->media->firstWhere('type', GigMediaType::Image);

            $orderAgg = $ordersByGig->get($gig->id);
            $activeQueue = (int) ($orderAgg->active_queue ?? 0);
            $completedOrders = (int) ($orderAgg->completed_cnt ?? 0);
            $cancelledOrders = (int) ($orderAgg->cancelled_cnt ?? 0);
            $realNetRevenue = (int) ($orderAgg->net_revenue_cents ?? 0);

            $impressions = (int) $gig->impressions_count;
            $clicks = (int) $gig->clicks_count;
            $orders = (int) $gig->orders_count;
            $saves = (int) $gig->saves_count;

            $estimatedNetPerOrder = (int) round(max(500, (int) ($gig->min_price_cents ?? 5000)) * 0.8);
            $revenueCents = $realNetRevenue > 0 ? $realNetRevenue : ($orders * $estimatedNetPerOrder);

            $totalActiveQueue += $activeQueue;
            $totalRevenueCents += $revenueCents;

            $ctrPercent = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
            $cvrPercent = $clicks > 0 ? round(($orders / $clicks) * 100, 2) : 0.0;
            $totalTerminated = $completedOrders + $cancelledOrders;
            $cancellationRate = $totalTerminated > 0 ? round(($cancelledOrders / $totalTerminated) * 100, 1) : 0.0;

            return [
                'id' => $gig->id,
                'title' => $gig->title,
                'slug' => $gig->slug,
                'status' => $gig->status->value,
                'status_label' => $gig->status->label(),
                'rejection_reason' => $gig->rejection_reason,
                'current_step' => $gig->current_step,
                'completed_steps' => $gig->completed_steps ?? [],
                'category' => $gig->category?->name,
                'subcategory' => $gig->subcategory?->name,
                'min_price_cents' => $gig->min_price_cents,
                'cover_url' => $cover ? ($cover->thumbnail_url ?? $cover->url) : null,
                'impressions_count' => $impressions,
                'clicks_count' => $clicks,
                'orders_count' => $orders,
                'saves_count' => $saves,
                'ctr_percent' => $ctrPercent,
                'cvr_percent' => $cvrPercent,
                'active_queue_count' => $activeQueue,
                'completed_orders_count' => max($completedOrders, $orders),
                'cancelled_orders_count' => $cancelledOrders,
                'cancellation_rate' => $cancellationRate,
                'revenue_cents' => $revenueCents,
                'ranking_score' => round((float) $gig->ranking_score, 1),
                'tier_label' => (string) ($gig->ranking_breakdown['tier_label'] ?? 'Standard Visibility'),
                'is_featured' => (bool) $gig->is_featured,
                'sparkline' => $telemetry->buildSparkline($gig, 14),
                'updated_at' => $gig->updated_at?->toIso8601String(),
            ];
        });

        $activeGigs = $allGigs->where('status', GigStatus::Active);
        $avgRank = $activeGigs->isNotEmpty()
            ? round((float) $activeGigs->avg('ranking_score'), 1)
            : ($allGigs->isNotEmpty() ? round((float) $allGigs->avg('ranking_score'), 1) : 50.0);

        return Inertia::render('seller/gigs/index', [
            'gigs' => $mappedGigs,
            'counts' => $counts,
            'activeFilter' => $statusFilter ?: 'all',
            'activeRange' => $rangeDays,
            'portfolioSummary' => [
                'total_impressions' => $totalImpressions,
                'total_clicks' => $totalClicks,
                'total_orders' => $totalOrders,
                'total_saves' => $totalSaves,
                'active_queue_count' => $totalActiveQueue,
                'total_revenue_cents' => $totalRevenueCents > 0 ? $totalRevenueCents : (int) $portfolioSeries['totals']['revenue_cents'],
                'overall_ctr_percent' => $totalImpressions > 0 ? round(($totalClicks / $totalImpressions) * 100, 2) : 0.0,
                'overall_cvr_percent' => $totalClicks > 0 ? round(($totalOrders / $totalClicks) * 100, 2) : 0.0,
                'avg_ranking_score' => $avgRank,
            ],
            'portfolioSeries' => $portfolioSeries,
            'gigLimit' => [
                'used' => $usedSlots,
                'max' => $maxSlots,
                'level' => $user->sellerLevel()->label(),
            ],
            'verifications' => $user->verificationChecklist(),
        ]);
    }

    public function stats(
        Request $request,
        Gig $gig,
        GigTelemetryService $telemetry,
        GigRankingService $rankingService,
    ): Response {
        $this->authorize('update', $gig);

        $rangeDays = (int) $request->integer('range', 30);
        if (! in_array($rangeDays, [7, 30, 90], true)) {
            $rangeDays = 30;
        }

        $gig->load([
            'seller.sellerProfile',
            'category:id,name,slug',
            'subcategory:id,name,slug',
            'serviceType:id,name,slug',
            'packages',
            'extras',
            'faqs',
            'tags',
            'requirements',
            'media',
        ]);

        $telemetry->ensureHistoricalBackfill($gig);
        $gig = $rankingService->recomputeGig($gig);

        $activeStatusValues = array_map(fn (OrderStatus $s) => $s->value, OrderStatus::activeValues());
        $activeQueue = Order::query()
            ->where('gig_id', $gig->id)
            ->whereIn('status', $activeStatusValues)
            ->count();

        $completedOrders = Order::query()
            ->where('gig_id', $gig->id)
            ->where('status', OrderStatus::Completed->value)
            ->count();

        $cancelledOrders = Order::query()
            ->where('gig_id', $gig->id)
            ->where('status', OrderStatus::Cancelled->value)
            ->count();

        $realNetRevenue = (int) Order::query()
            ->where('gig_id', $gig->id)
            ->whereNotIn('status', [OrderStatus::PendingPayment->value, OrderStatus::Cancelled->value])
            ->sum('seller_net_cents');

        $impressions = (int) $gig->impressions_count;
        $clicks = (int) $gig->clicks_count;
        $orders = (int) $gig->orders_count;
        $saves = (int) $gig->saves_count;

        $estimatedNetPerOrder = (int) round(max(500, (int) ($gig->min_price_cents ?? 5000)) * 0.8);
        $revenueCents = $realNetRevenue > 0 ? $realNetRevenue : ($orders * $estimatedNetPerOrder);
        $avgOrderValueCents = $orders > 0 ? (int) round($revenueCents / $orders) : $estimatedNetPerOrder;

        $ctrPercent = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
        $cvrPercent = $clicks > 0 ? round(($orders / $clicks) * 100, 2) : 0.0;
        $totalTerminated = $completedOrders + $cancelledOrders;
        $cancellationRate = $totalTerminated > 0 ? round(($cancelledOrders / $totalTerminated) * 100, 1) : 0.0;

        $reviewStats = Review::query()
            ->where('gig_id', $gig->id)
            ->where('reviewer_role', 'buyer')
            ->where('is_public', true)
            ->selectRaw('COUNT(*) as cnt, COALESCE(AVG(overall_rating), 0) as avg_rating')
            ->first();

        $gigReviewsCount = (int) ($reviewStats->cnt ?? 0);
        $gigRatingAvg = $gigReviewsCount > 0
            ? round((float) ($reviewStats->avg_rating ?? 0.0), 2)
            : ($gig->seller->sellerProfile?->rating_avg !== null ? round((float) $gig->seller->sellerProfile->rating_avg, 2) : null);

        /** @var GigMedia|null $cover */
        $cover = $gig->media->firstWhere('type', GigMediaType::Image);

        $recentOrders = Order::query()
            ->where('gig_id', $gig->id)
            ->with('buyer:id,name,username,avatar_path,country_code')
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'package_tier' => $o->package_tier->value,
                'package_name' => $o->package_name,
                'status' => $o->status->value,
                'status_label' => $o->status->label(),
                'seller_net_cents' => $o->seller_net_cents,
                'total_cents' => $o->total_cents,
                'buyer' => [
                    'name' => $o->buyer->name,
                    'username' => $o->buyer->username,
                    'country_code' => $o->buyer->country_code,
                ],
                'created_at' => $o->created_at?->toIso8601String(),
                'due_at' => $o->due_at?->toIso8601String(),
            ])
            ->values();

        $recentReviews = Review::query()
            ->where('gig_id', $gig->id)
            ->where('reviewer_role', 'buyer')
            ->where('is_public', true)
            ->with('reviewer:id,name,username,country_code')
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (Review $r) => [
                'id' => $r->id,
                'overall_rating' => round((float) $r->overall_rating, 1),
                'rating_communication' => $r->rating_communication,
                'rating_quality' => $r->rating_quality,
                'rating_value' => $r->rating_value,
                'comment' => $r->comment,
                'reviewer_name' => $r->reviewer->name,
                'reviewer_country' => $r->reviewer->country_code,
                'created_at' => $r->created_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('seller/gigs/stats', [
            'activeRange' => $rangeDays,
            'gig' => [
                'id' => $gig->id,
                'title' => $gig->title,
                'slug' => $gig->slug,
                'status' => $gig->status->value,
                'status_label' => $gig->status->label(),
                'rejection_reason' => $gig->rejection_reason,
                'has_three_packages' => $gig->has_three_packages,
                'min_price_cents' => $gig->min_price_cents,
                'cover_url' => $cover ? ($cover->thumbnail_url ?? $cover->url) : null,
                'category' => $gig->category?->only(['id', 'name', 'slug']),
                'subcategory' => $gig->subcategory?->only(['id', 'name', 'slug']),
                'service_type' => $gig->serviceType?->only(['id', 'name', 'slug']),
                'description_text' => $gig->description_text,
                'tags' => $gig->tags->pluck('tag')->values(),
                'faqs' => $gig->faqs->map(fn ($f) => ['id' => $f->id, 'question' => $f->question, 'answer' => $f->answer])->values(),
                'extras' => $gig->extras->where('is_enabled', true)->values()->map(fn ($e) => [
                    'id' => $e->id,
                    'title' => $e->title,
                    'price_cents' => $e->price_cents,
                    'extra_days' => $e->extra_days,
                ]),
                'requirements_count' => $gig->requirements->count(),
                'media_count' => $gig->media->count(),
                'ranking_score' => round((float) $gig->ranking_score, 2),
                'is_featured' => (bool) $gig->is_featured,
                'admin_boost_score' => round((float) $gig->admin_boost_score, 2),
                'ranking_breakdown' => $gig->ranking_breakdown,
                'published_at' => $gig->published_at?->toIso8601String(),
                'ranked_at' => $gig->ranked_at?->toIso8601String(),
            ],
            'performance' => [
                'impressions_count' => $impressions,
                'clicks_count' => $clicks,
                'ctr_percent' => $ctrPercent,
                'orders_count' => $orders,
                'cvr_percent' => $cvrPercent,
                'saves_count' => $saves,
                'active_queue_count' => $activeQueue,
                'completed_orders_count' => max($completedOrders, $orders),
                'cancelled_orders_count' => $cancelledOrders,
                'cancellation_rate' => $cancellationRate,
                'revenue_cents' => $revenueCents,
                'avg_order_value_cents' => $avgOrderValueCents,
                'reviews_count' => $gigReviewsCount > 0
                    ? $gigReviewsCount
                    : ($gig->seller->sellerProfile !== null ? (int) $gig->seller->sellerProfile->reviews_count : 0),
                'rating_avg' => $gigRatingAvg,
            ],
            'timeSeries' => $telemetry->buildTimeSeries([$gig->id], $rangeDays),
            'packageBreakdown' => $telemetry->buildPackageBreakdown($gig),
            'categoryBenchmarks' => $telemetry->buildCategoryBenchmarks($gig),
            'recentOrders' => $recentOrders,
            'recentReviews' => $recentReviews,
        ]);
    }

    public function preview(Request $request, Gig $gig): Response
    {
        $this->authorize('view', $gig);

        $gig->load([
            'seller.sellerProfile.skills',
            'category:id,name,slug',
            'subcategory:id,name,slug',
            'serviceType:id,name,slug',
            'packages',
            'extras',
            'faqs',
            'tags',
            'requirements',
            'metadataValues.attribute',
            'metadataValues.option',
            'media',
        ]);

        $featureLabels = $gig->subcategory
            ? $gig->subcategory->packageFeatures()->pluck('label', 'key')->all()
            : [];

        /** @var SellerProfile|null $sellerProfile */
        $sellerProfile = $gig->seller->sellerProfile;

        return Inertia::render('gigs/show', [
            'isPreview' => true,
            'gig' => [
                'id' => $gig->id,
                'title' => $gig->title,
                'slug' => $gig->slug,
                'status' => $gig->status->value,
                'status_label' => $gig->status->label(),
                'has_three_packages' => $gig->has_three_packages,
                'description_html' => $gig->description_html,
                'category' => $gig->category?->only(['id', 'name', 'slug']),
                'subcategory' => $gig->subcategory?->only(['id', 'name', 'slug']),
                'service_type' => $gig->serviceType?->only(['id', 'name', 'slug']),
                'tags' => $gig->tags->pluck('tag')->values(),
                'metadata' => $gig->metadataValues
                    ->groupBy(fn ($mv) => $mv->attribute->name)
                    ->map(fn ($items) => $items->map(fn ($mv) => $mv->option->label)->values()),
                'packages' => $gig->packages
                    ->where('is_active', true)
                    ->sortBy(fn (GigPackage $p) => $p->tier->order())
                    ->values()
                    ->map(fn (GigPackage $p) => [
                        'tier' => $p->tier->value,
                        'label' => $p->tier->label(),
                        'name' => $p->name,
                        'description' => $p->description,
                        'delivery_days' => $p->delivery_days,
                        'revisions' => $p->revisions,
                        'price_cents' => $p->price_cents,
                        'features' => $p->features ?? [],
                    ]),
                'feature_labels' => $featureLabels,
                'extras' => $gig->extras->where('is_enabled', true)->values()->map(fn ($e) => [
                    'id' => $e->id,
                    'type' => $e->type->value,
                    'package_tier' => $e->package_tier?->value,
                    'title' => $e->title,
                    'description' => $e->description,
                    'price_cents' => $e->price_cents,
                    'extra_days' => $e->extra_days,
                ]),
                'faqs' => $gig->faqs->map(fn ($f) => ['id' => $f->id, 'question' => $f->question, 'answer' => $f->answer]),
                'requirements_count' => $gig->requirements->count(),
                'media' => $gig->media->map(fn (GigMedia $m) => [
                    'id' => $m->id,
                    'type' => $m->type->value,
                    'url' => $m->url,
                    'thumbnail_url' => $m->thumbnail_url,
                    'original_name' => $m->original_name,
                    'duration_seconds' => $m->duration_seconds,
                ]),
            ],
            'seller' => [
                'name' => $sellerProfile !== null ? $sellerProfile->display_name : $gig->seller->name,
                'username' => $gig->seller->username,
                'avatar' => $gig->seller->avatar,
                'country_code' => $gig->seller->country_code,
                'tagline' => $sellerProfile !== null ? ($sellerProfile->tagline ?? $gig->seller->headline) : $gig->seller->headline,
                'bio' => $sellerProfile?->bio,
                'level' => $gig->seller->sellerLevel()->label(),
                'languages' => $sellerProfile !== null ? $sellerProfile->languages : [],
                'skills' => $sellerProfile !== null ? $sellerProfile->skills->pluck('name')->values()->all() : [],
                'rating_avg' => $sellerProfile?->rating_avg,
                'reviews_count' => $sellerProfile !== null ? $sellerProfile->reviews_count : 0,
                'completed_orders_count' => $sellerProfile !== null ? $sellerProfile->completed_orders_count : 0,
            ],
        ]);
    }

    public function togglePause(Gig $gig): RedirectResponse
    {
        $this->authorize('update', $gig);

        if (! $gig->status->canTogglePause()) {
            return back()->with('error', __('Only active or paused gigs can be toggled.'));
        }

        $next = $gig->status === GigStatus::Active ? GigStatus::Paused : GigStatus::Active;
        $gig->forceFill(['status' => $next])->save();

        return back()->with('success', $next === GigStatus::Paused ? __('Gig paused.') : __('Gig is now active.'));
    }

    public function destroy(Gig $gig): RedirectResponse
    {
        $this->authorize('delete', $gig);

        $gig->delete();

        return redirect()->route('seller.gigs.index')->with('success', __('Gig deleted.'));
    }
}
