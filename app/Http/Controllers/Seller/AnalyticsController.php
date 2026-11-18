<?php

namespace App\Http\Controllers\Seller;

use App\Enums\GigStatus;
use App\Http\Controllers\Controller;
use App\Models\Gig;
use App\Models\PlatformSetting;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\Ranking\GigRankingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function index(Request $request, GigRankingService $rankingService): Response
    {
        /** @var User $seller */
        $seller = $request->user();

        $gigs = Gig::query()
            ->where('user_id', $seller->id)
            ->with([
                'seller.sellerProfile',
                'category:id,name',
                'subcategory:id,name',
                'packages',
                'media',
                'faqs',
                'tags',
                'requirements',
            ])
            ->orderByDesc('is_featured')
            ->orderByDesc('ranking_score')
            ->latest('id')
            ->get()
            ->map(function (Gig $gig) use ($rankingService): Gig {
                if ($gig->ranking_breakdown === null) {
                    return $rankingService->recomputeGig($gig);
                }

                return $gig;
            });

        $totalImpressions = (int) $gigs->sum('impressions_count');
        $totalClicks = (int) $gigs->sum('clicks_count');
        $totalOrders = (int) $gigs->sum('orders_count');
        $totalSaves = (int) $gigs->sum('saves_count');

        $activeGigs = $gigs->where('status', GigStatus::Active);
        $avgRankingScore = $activeGigs->isNotEmpty()
            ? round((float) $activeGigs->avg('ranking_score'), 1)
            : ($gigs->isNotEmpty() ? round((float) $gigs->avg('ranking_score'), 1) : 50.0);

        /** @var SellerProfile|null $profile */
        $profile = $seller->sellerProfile;

        return Inertia::render('seller/analytics', [
            'summary' => [
                'total_gigs' => $gigs->count(),
                'active_gigs' => $activeGigs->count(),
                'featured_gigs' => $gigs->where('is_featured', true)->count(),
                'avg_ranking_score' => $avgRankingScore,
                'total_impressions' => $totalImpressions,
                'total_clicks' => $totalClicks,
                'total_orders' => $totalOrders,
                'total_saves' => $totalSaves,
                'overall_ctr_percent' => $totalImpressions > 0 ? round(($totalClicks / $totalImpressions) * 100, 2) : 0.0,
                'overall_cvr_percent' => $totalClicks > 0 ? round(($totalOrders / $totalClicks) * 100, 2) : 0.0,
                'seller_level' => $seller->sellerLevel()->label(),
                'completion_rate' => $profile !== null ? (float) $profile->completion_rate : 100.0,
                'on_time_rate' => $profile !== null ? (float) $profile->on_time_rate : 100.0,
                'rating_avg' => $profile?->rating_avg !== null ? round((float) $profile->rating_avg, 2) : null,
                'reviews_count' => $profile !== null ? (int) $profile->reviews_count : 0,
                'is_pro_verified' => $profile !== null && (bool) $profile->is_pro_verified,
            ],
            'rankingRules' => PlatformSetting::gigRankingRules(),
            'gigs' => $gigs->map(function (Gig $gig): array {
                $impressions = (int) $gig->impressions_count;
                $clicks = (int) $gig->clicks_count;
                $orders = (int) $gig->orders_count;

                return [
                    'id' => $gig->id,
                    'title' => $gig->title,
                    'slug' => $gig->slug,
                    'status' => $gig->status->value,
                    'status_label' => $gig->status->label(),
                    'category' => $gig->category?->name,
                    'subcategory' => $gig->subcategory?->name,
                    'min_price_cents' => $gig->min_price_cents,
                    'impressions_count' => $impressions,
                    'clicks_count' => $clicks,
                    'orders_count' => $orders,
                    'saves_count' => (int) $gig->saves_count,
                    'ctr_percent' => $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0,
                    'cvr_percent' => $clicks > 0 ? round(($orders / $clicks) * 100, 2) : 0.0,
                    'ranking_score' => round((float) $gig->ranking_score, 2),
                    'is_featured' => (bool) $gig->is_featured,
                    'admin_boost_score' => round((float) $gig->admin_boost_score, 2),
                    'ranking_breakdown' => $gig->ranking_breakdown,
                    'ranked_at' => $gig->ranked_at?->toIso8601String(),
                ];
            })->values(),
        ]);
    }

    public function refresh(Request $request, GigRankingService $rankingService): RedirectResponse
    {
        /** @var User $seller */
        $seller = $request->user();

        $count = $rankingService->recomputeForSeller($seller->id);

        return back()->with('success', __('Recomputed ranking scores and diagnostics for :count of your gigs.', ['count' => $count]));
    }
}
