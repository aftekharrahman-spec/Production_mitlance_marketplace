<?php

namespace App\Services\Ranking;

use App\Enums\GigMediaType;
use App\Enums\OrderStatus;
use App\Enums\SellerLevel;
use App\Models\Gig;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\Review;
use Illuminate\Database\Eloquent\Collection;

class GigRankingService
{
    /**
     * Compute the Fiverr-style 6-pillar composite ranking score and breakdown for a Gig.
     *
     * @return array{
     *     score: float,
     *     breakdown: array{
     *         pillars: array{
     *             rating: array{score: float, max: float, normalized: float, bayesian_rating: float, gig_rating_avg: float, gig_reviews_count: int, seller_rating_avg: float, seller_reviews_count: int},
     *             reliability: array{score: float, max: float, normalized: float, completion_rate: float, on_time_rate: float, cancelled_orders_90d: int},
     *             conversion: array{score: float, max: float, normalized: float, impressions: int, clicks: int, orders: int, saves: int, ctr_percent: float, cvr_percent: float},
     *             authority: array{score: float, max: float, normalized: float, level: string, is_pro_verified: bool},
     *             quality: array{score: float, max: float, normalized: float, has_three_packages: bool, images_count: int, has_video_or_pdf: bool, faqs_count: int, tags_count: int, description_length: int},
     *             freshness: array{score: float, max: float, normalized: float, is_honeymoon: bool, days_since_published: int, recent_orders_30d: int, active_queue_orders: int, queue_penalty: float}
     *         },
     *         modifiers: array{
     *             is_featured: bool,
     *             featured_boost: float,
     *             admin_boost_score: float
     *         },
     *         raw_pillar_total: float,
     *         final_score: float,
     *         tier_label: string,
     *         optimization_tips: list<string>,
     *         computed_at: string
     *     }
     * }
     */
    public function scoreGig(Gig $gig): array
    {
        $rules = PlatformSetting::gigRankingRules();

        $gig->loadMissing([
            'seller.sellerProfile',
            'packages',
            'media',
            'faqs',
            'tags',
            'requirements',
        ]);

        $seller = $gig->seller;
        $profile = $seller?->sellerProfile;

        // 1. Bayesian Rating & Review Confidence
        $gigReviewStats = Review::query()
            ->where('gig_id', $gig->id)
            ->where('reviewer_role', 'buyer')
            ->where('is_public', true)
            ->selectRaw('COUNT(*) as cnt, COALESCE(AVG(overall_rating), 0) as avg_rating')
            ->first();

        $gigReviewsCount = (int) ($gigReviewStats->cnt ?? 0);
        $gigRatingAvg = round((float) ($gigReviewStats->avg_rating ?? 0.0), 2);

        $sellerReviewsCount = $profile !== null ? (int) $profile->reviews_count : 0;
        $sellerRatingAvg = $profile?->rating_avg !== null ? round((float) $profile->rating_avg, 2) : 0.0;

        // Use gig-level reviews if available, blended with seller-level reputation
        $effectiveCount = $gigReviewsCount > 0
            ? ($gigReviewsCount + (int) round($sellerReviewsCount * 0.35))
            : $sellerReviewsCount;
        $effectiveAvg = $gigReviewsCount > 0
            ? (($gigRatingAvg * 0.7) + (($sellerRatingAvg > 0 ? $sellerRatingAvg : $gigRatingAvg) * 0.3))
            : ($sellerRatingAvg > 0 ? $sellerRatingAvg : $rules['bayesian_prior_mean']);

        $priorWeight = $rules['bayesian_prior_weight'];
        $priorMean = $rules['bayesian_prior_mean'];

        $bayesianRating = (($priorWeight * $priorMean) + ($effectiveCount * $effectiveAvg))
            / max(1.0, $priorWeight + $effectiveCount);

        // Normalize Bayesian rating [3.0 -> 0, 5.0 -> 1.0] + review volume confidence bonus (up to +0.12)
        $ratingBaseNorm = max(0.0, min(1.0, ($bayesianRating - 3.0) / 2.0));
        $volumeConfidence = min(0.12, log10(1 + $effectiveCount) * 0.08);
        $ratingNormalized = max(0.0, min(1.0, ($ratingBaseNorm * 0.88) + $volumeConfidence));
        $ratingScore = round($ratingNormalized * $rules['rating_weight'], 2);

        // 2. Seller Reliability & Order Fulfillment Health
        $completionRate = $profile !== null ? (float) $profile->completion_rate : 100.0;
        $onTimeRate = $profile !== null ? (float) $profile->on_time_rate : 100.0;

        $cancelledOrders90d = Order::query()
            ->where('gig_id', $gig->id)
            ->where('status', OrderStatus::Cancelled->value)
            ->where('updated_at', '>=', now()->subDays(90))
            ->count();

        $reliabilityRaw = (($completionRate / 100.0) * 0.55) + (($onTimeRate / 100.0) * 0.45);
        $cancellationPenalty = min(0.45, $cancelledOrders90d * 0.12);
        $reliabilityNormalized = max(0.0, min(1.0, $reliabilityRaw - $cancellationPenalty));
        $reliabilityScore = round($reliabilityNormalized * $rules['reliability_weight'], 2);

        // 3. Funnel Conversion Efficiency (CTR, CVR, Volume & Saves)
        $impressions = max(0, (int) $gig->impressions_count);
        $clicks = max(0, (int) $gig->clicks_count);
        $orders = max(0, (int) $gig->orders_count);
        $saves = max(0, (int) $gig->saves_count);

        // Laplace-smoothed CTR (prior: 4 clicks per 100 impressions = 4%)
        $smoothedCtr = ($clicks + 2.0) / ($impressions + 50.0);
        // Target benchmark CTR: 8%+ achieves 1.0
        $ctrNorm = max(0.0, min(1.0, $smoothedCtr / 0.08));

        // Laplace-smoothed CVR (prior: 1 order per 25 clicks = 4%)
        $smoothedCvr = ($orders + 0.6) / ($clicks + 15.0);
        // Target benchmark CVR: 10%+ achieves 1.0
        $cvrNorm = max(0.0, min(1.0, $smoothedCvr / 0.10));

        // Log-scaled order & save momentum
        $volumeNorm = max(0.0, min(1.0, (log10(1 + $orders) / 2.0) + min(0.20, log10(1 + $saves) * 0.10)));

        $conversionNormalized = max(0.0, min(1.0, ($ctrNorm * 0.35) + ($cvrNorm * 0.35) + ($volumeNorm * 0.30)));
        $conversionScore = round($conversionNormalized * $rules['conversion_weight'], 2);

        $ctrPercent = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
        $cvrPercent = $clicks > 0 ? round(($orders / $clicks) * 100, 2) : 0.0;

        // 4. Seller Tier & Pro Authority
        $levelEnum = $profile?->level instanceof SellerLevel ? $profile->level : SellerLevel::New;
        $isPro = $profile !== null && (bool) $profile->is_pro_verified;

        $levelBase = match ($levelEnum) {
            SellerLevel::TopRated => 0.85,
            SellerLevel::Level2 => 0.68,
            SellerLevel::Level1 => 0.50,
            SellerLevel::New => 0.32,
        };
        $authorityNormalized = max(0.0, min(1.0, $levelBase + ($isPro ? 0.15 : 0.0)));
        $authorityScore = round($authorityNormalized * $rules['authority_weight'], 2);

        // 5. Listing Completeness & Richness Quality
        $activePackagesCount = $gig->packages->where('is_active', true)->count();
        $hasThreePackages = (bool) $gig->has_three_packages && $activePackagesCount >= 3;
        $imagesCount = $gig->media->where('type', GigMediaType::Image)->count();
        $hasVideoOrPdf = $gig->media->whereIn('type', [GigMediaType::Video, GigMediaType::Pdf])->isNotEmpty();
        $faqsCount = $gig->faqs->count();
        $tagsCount = $gig->tags->count();
        $requirementsCount = $gig->requirements->count();
        $descLength = mb_strlen(trim((string) ($gig->description_text ?? strip_tags((string) $gig->description_html))));

        $qualityPoints = 0.0;
        $qualityPoints += $hasThreePackages ? 0.22 : ($activePackagesCount >= 1 ? 0.10 : 0.0);
        $qualityPoints += $imagesCount >= 3 ? 0.22 : ($imagesCount >= 1 ? 0.12 : 0.0);
        $qualityPoints += $hasVideoOrPdf ? 0.14 : 0.0;
        $qualityPoints += $faqsCount >= 2 ? 0.14 : ($faqsCount === 1 ? 0.07 : 0.0);
        $qualityPoints += $tagsCount >= 3 ? 0.12 : ($tagsCount >= 1 ? 0.06 : 0.0);
        $qualityPoints += $descLength >= 250 ? 0.10 : ($descLength >= 100 ? 0.05 : 0.0);
        $qualityPoints += $requirementsCount >= 1 ? 0.06 : 0.0;

        $qualityNormalized = max(0.0, min(1.0, $qualityPoints));
        $qualityScore = round($qualityNormalized * $rules['quality_weight'], 2);

        // 6. Freshness, Honeymoon Discovery Boost & Active Queue Load Balance
        $publishedAt = $gig->published_at ?? $gig->created_at ?? now();
        $daysSincePublished = max(0, (int) $publishedAt->diffInDays(now()));
        $honeymoonDays = $rules['honeymoon_days'];
        $isHoneymoon = $daysSincePublished <= $honeymoonDays && $orders < 5;

        $honeymoonNorm = $isHoneymoon
            ? max(0.35, 1.0 - (($daysSincePublished / max(1, $honeymoonDays)) * 0.55))
            : 0.45;

        $recentOrders30d = Order::query()
            ->where('gig_id', $gig->id)
            ->where('status', OrderStatus::Completed->value)
            ->where('completed_at', '>=', now()->subDays(30))
            ->count();

        $activeQueueOrders = Order::query()
            ->where('gig_id', $gig->id)
            ->whereIn('status', array_map(fn (OrderStatus $s) => $s->value, OrderStatus::activeValues()))
            ->count();

        $momentumBonus = min(0.55, $recentOrders30d * 0.14);
        // Penalize overloaded queues (> 5 active orders in queue) to distribute buyer demand fairly
        $queuePenalty = $activeQueueOrders > 5
            ? min(0.50, ($activeQueueOrders - 5) * 0.08)
            : 0.0;

        $freshnessNormalized = max(0.0, min(1.0, $honeymoonNorm + $momentumBonus - $queuePenalty));
        $freshnessScore = round($freshnessNormalized * $rules['freshness_weight'], 2);

        // Total & Modifiers
        $rawPillarTotal = round(
            $ratingScore + $reliabilityScore + $conversionScore + $authorityScore + $qualityScore + $freshnessScore,
            2
        );

        $featuredBoost = $gig->is_featured ? $rules['featured_boost'] : 0.0;
        $adminBoost = (float) $gig->admin_boost_score;

        $finalScore = round(max(1.0, min(100.0, $rawPillarTotal + $featuredBoost + $adminBoost)), 2);

        $tierLabel = match (true) {
            $gig->is_featured => "Mitlance's Choice",
            $finalScore >= 82.0 => 'Top Performing',
            $finalScore >= 68.0 => 'Rising Talent',
            $finalScore >= 50.0 => 'Standard Visibility',
            default => 'Needs Optimization',
        };

        $tips = $this->buildOptimizationTips(
            hasThreePackages: $hasThreePackages,
            imagesCount: $imagesCount,
            hasVideoOrPdf: $hasVideoOrPdf,
            faqsCount: $faqsCount,
            tagsCount: $tagsCount,
            descLength: $descLength,
            ctrPercent: $ctrPercent,
            impressions: $impressions,
            completionRate: $completionRate,
            onTimeRate: $onTimeRate,
            activeQueueOrders: $activeQueueOrders
        );

        return [
            'score' => $finalScore,
            'breakdown' => [
                'pillars' => [
                    'rating' => [
                        'score' => $ratingScore,
                        'max' => $rules['rating_weight'],
                        'normalized' => round($ratingNormalized, 3),
                        'bayesian_rating' => round($bayesianRating, 2),
                        'gig_rating_avg' => $gigRatingAvg,
                        'gig_reviews_count' => $gigReviewsCount,
                        'seller_rating_avg' => $sellerRatingAvg,
                        'seller_reviews_count' => $sellerReviewsCount,
                    ],
                    'reliability' => [
                        'score' => $reliabilityScore,
                        'max' => $rules['reliability_weight'],
                        'normalized' => round($reliabilityNormalized, 3),
                        'completion_rate' => $completionRate,
                        'on_time_rate' => $onTimeRate,
                        'cancelled_orders_90d' => $cancelledOrders90d,
                    ],
                    'conversion' => [
                        'score' => $conversionScore,
                        'max' => $rules['conversion_weight'],
                        'normalized' => round($conversionNormalized, 3),
                        'impressions' => $impressions,
                        'clicks' => $clicks,
                        'orders' => $orders,
                        'saves' => $saves,
                        'ctr_percent' => $ctrPercent,
                        'cvr_percent' => $cvrPercent,
                    ],
                    'authority' => [
                        'score' => $authorityScore,
                        'max' => $rules['authority_weight'],
                        'normalized' => round($authorityNormalized, 3),
                        'level' => $levelEnum->value,
                        'is_pro_verified' => $isPro,
                    ],
                    'quality' => [
                        'score' => $qualityScore,
                        'max' => $rules['quality_weight'],
                        'normalized' => round($qualityNormalized, 3),
                        'has_three_packages' => $hasThreePackages,
                        'images_count' => $imagesCount,
                        'has_video_or_pdf' => $hasVideoOrPdf,
                        'faqs_count' => $faqsCount,
                        'tags_count' => $tagsCount,
                        'description_length' => $descLength,
                    ],
                    'freshness' => [
                        'score' => $freshnessScore,
                        'max' => $rules['freshness_weight'],
                        'normalized' => round($freshnessNormalized, 3),
                        'is_honeymoon' => $isHoneymoon,
                        'days_since_published' => $daysSincePublished,
                        'recent_orders_30d' => $recentOrders30d,
                        'active_queue_orders' => $activeQueueOrders,
                        'queue_penalty' => round($queuePenalty, 2),
                    ],
                ],
                'modifiers' => [
                    'is_featured' => (bool) $gig->is_featured,
                    'featured_boost' => $featuredBoost,
                    'admin_boost_score' => $adminBoost,
                ],
                'raw_pillar_total' => $rawPillarTotal,
                'final_score' => $finalScore,
                'tier_label' => $tierLabel,
                'optimization_tips' => $tips,
                'computed_at' => now()->toIso8601String(),
            ],
        ];
    }

    /**
     * Recompute and persist the ranking score and breakdown for a single Gig.
     */
    public function recomputeGig(Gig $gig): Gig
    {
        $savesCount = $gig->savedByUsers()->count();
        $gig->saves_count = $savesCount;

        $result = $this->scoreGig($gig);

        $gig->forceFill([
            'saves_count' => $savesCount,
            'ranking_score' => $result['score'],
            'ranking_breakdown' => $result['breakdown'],
            'ranked_at' => now(),
        ])->saveQuietly();

        return $gig;
    }

    /**
     * Recompute rankings for all gigs owned by a specific seller.
     */
    public function recomputeForSeller(int $sellerId): int
    {
        $count = 0;

        /** @var Collection<int, Gig> $gigs */
        $gigs = Gig::query()
            ->where('user_id', $sellerId)
            ->with(['seller.sellerProfile', 'packages', 'media', 'faqs', 'tags', 'requirements'])
            ->get();

        foreach ($gigs as $gig) {
            $this->recomputeGig($gig);
            $count++;
        }

        return $count;
    }

    /**
     * Recompute rankings for all non-deleted gigs on the platform.
     */
    public function recomputeAll(): int
    {
        $count = 0;

        Gig::query()
            ->with(['seller.sellerProfile', 'packages', 'media', 'faqs', 'tags', 'requirements'])
            ->chunkById(100, function (Collection $gigs) use (&$count): void {
                /** @var Gig $gig */
                foreach ($gigs as $gig) {
                    $this->recomputeGig($gig);
                    $count++;
                }
            });

        return $count;
    }

    /**
     * @return list<string>
     */
    private function buildOptimizationTips(
        bool $hasThreePackages,
        int $imagesCount,
        bool $hasVideoOrPdf,
        int $faqsCount,
        int $tagsCount,
        int $descLength,
        float $ctrPercent,
        int $impressions,
        float $completionRate,
        float $onTimeRate,
        int $activeQueueOrders
    ): array {
        $tips = [];

        if (! $hasThreePackages) {
            $tips[] = 'Enable all 3 pricing tiers (Basic, Standard, Premium) to unlock +12% listing quality weight and capture wider buyer budgets.';
        }

        if ($imagesCount < 3) {
            $tips[] = 'Upload at least 3 high-resolution portfolio gallery images to boost visual click-through rates and listing completeness.';
        }

        if (! $hasVideoOrPdf) {
            $tips[] = 'Add an explainer video or PDF case-study attachment to earn the rich-media ranking bonus.';
        }

        if ($faqsCount < 2) {
            $tips[] = 'Add at least 2 detailed FAQs to reduce buyer friction and improve conversion score.';
        }

        if ($tagsCount < 3) {
            $tips[] = 'Include 3–5 targeted search tags so your gig matches high-intent buyer keywords.';
        }

        if ($descLength < 250) {
            $tips[] = 'Expand your gig description to at least 250 characters covering deliverables, process, and tech stack.';
        }

        if ($impressions >= 25 && $ctrPercent < 3.0) {
            $tips[] = 'Your click-through rate is below 3%. Test a clearer thumbnail headline or sharper starting price.';
        }

        if ($completionRate < 95.0) {
            $tips[] = 'Maintain an order completion rate above 95%—cancellations heavily penalize search placement.';
        }

        if ($onTimeRate < 95.0) {
            $tips[] = 'Deliver orders before the deadline to keep your on-time reliability score at 95%+.';
        }

        if ($activeQueueOrders > 5) {
            $tips[] = 'Your active order queue is above 5 orders; complete pending deliveries to lift temporary queue load throttling.';
        }

        if ($tips === []) {
            $tips[] = 'Your gig is fully optimized across all 6 ranking pillars! Stay online and respond quickly to maintain peak placement.';
        }

        return $tips;
    }
}
