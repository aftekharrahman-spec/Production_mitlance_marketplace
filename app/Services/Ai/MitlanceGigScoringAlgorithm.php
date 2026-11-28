<?php

namespace App\Services\Ai;

use App\Enums\GigMediaType;
use App\Enums\GigStatus;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigPackage;
use App\Models\GigTag;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Services\HtmlSanitizer;

/**
 * Deterministic 7-Pillar Mathematical Gig Scoring, Live Mitlance Marketplace Benchmarking,
 * Ranking Forecast & Side-by-Side Comparison Engine.
 */
class MitlanceGigScoringAlgorithm
{
    /** @var array<string, float> */
    public const WEIGHTS = [
        'seo' => 0.20,
        'pricing' => 0.20,
        'copy' => 0.15,
        'offer' => 0.15,
        'trust' => 0.10,
        'media' => 0.10,
        'ranking_fit' => 0.10,
    ];

    public function __construct(
        private readonly HtmlSanitizer $sanitizer,
    ) {}

    /**
     * Pull real live Mitlance marketplace statistics for a category/subcategory
     * to power pricing Z-scores, keyword overlap, and supply/demand opportunity ratios.
     *
     * @return array{
     *     category_name: string,
     *     subcategory_name: string|null,
     *     active_gigs_count: int,
     *     median_basic_price_cents: int,
     *     q1_price_cents: int,
     *     q3_price_cents: int,
     *     iqr_price_cents: int,
     *     avg_delivery_days: float,
     *     avg_ranking_score: float,
     *     recent_orders_90d: int,
     *     competition_level: string,
     *     top_keywords: list<string>
     * }
     */
    public function marketSnapshot(?int $categoryId, ?int $subcategoryId = null): array
    {
        $category = $categoryId !== null ? Category::query()->find($categoryId) : null;
        $subcategory = $subcategoryId !== null ? Category::query()->find($subcategoryId) : null;

        $baseQuery = Gig::query()->where('status', GigStatus::Active->value);
        if ($subcategory !== null) {
            $scoped = (clone $baseQuery)->where('subcategory_id', $subcategory->id);
            if ($scoped->count() >= 3) {
                $baseQuery = $scoped;
            } elseif ($category !== null) {
                $baseQuery = (clone $baseQuery)->where('category_id', $category->id);
            }
        } elseif ($category !== null) {
            $baseQuery = (clone $baseQuery)->where('category_id', $category->id);
        }

        $gigs = $baseQuery
            ->select(['id', 'title', 'min_price_cents', 'ranking_score'])
            ->with(['packages' => fn ($q) => $q->where('tier', 'basic')->select(['id', 'gig_id', 'delivery_days', 'price_cents'])])
            ->orderByDesc('ranking_score')
            ->limit(80)
            ->get();

        $activeCount = $gigs->count();
        $prices = $gigs->pluck('min_price_cents')
            ->filter(fn ($p) => is_numeric($p) && (int) $p >= 500)
            ->map(fn ($p) => (int) $p)
            ->sort()
            ->values()
            ->all();

        if ($prices === []) {
            // Sensible marketplace baseline when a brand-new niche has zero active listings yet
            $prices = [3500, 7500, 12000, 20000, 35000];
        }

        $q1 = $this->percentile($prices, 0.25);
        $median = $this->percentile($prices, 0.50);
        $q3 = $this->percentile($prices, 0.75);
        $iqr = max(1500, $q3 - $q1);

        $deliveryDays = [];
        foreach ($gigs as $g) {
            $basic = $g->packages->first();
            if ($basic !== null && $basic->delivery_days > 0) {
                $deliveryDays[] = (int) $basic->delivery_days;
            }
        }
        $avgDelivery = $deliveryDays !== [] ? round(array_sum($deliveryDays) / count($deliveryDays), 1) : 4.0;
        $avgRanking = $activeCount > 0 ? round((float) $gigs->avg('ranking_score'), 2) : 62.0;

        $gigIds = $gigs->pluck('id')->all();
        $recentOrders90d = $gigIds !== []
            ? Order::query()->whereIn('gig_id', $gigIds)->where('created_at', '>=', now()->subDays(90))->count()
            : 0;

        // Extract top category tags + title keywords from top-ranked live gigs
        $tagKeywords = $gigIds !== []
            ? GigTag::query()
                ->whereIn('gig_id', $gigIds)
                ->selectRaw('LOWER(tag) as kw, COUNT(*) as cnt')
                ->groupBy('kw')
                ->orderByDesc('cnt')
                ->limit(12)
                ->pluck('kw')
                ->map(fn ($k) => (string) $k)
                ->all()
            : [];

        $titleTokens = [];
        foreach ($gigs->take(20) as $g) {
            foreach ($this->tokenize($g->title) as $tok) {
                $titleTokens[$tok] = ($titleTokens[$tok] ?? 0) + 1;
            }
        }
        arsort($titleTokens);
        $topKeywords = array_values(array_unique(array_merge(
            $tagKeywords,
            array_slice(array_keys($titleTokens), 0, 12),
            $category ? $this->tokenize($category->name) : [],
            $subcategory ? $this->tokenize($subcategory->name) : [],
        )));
        $topKeywords = array_slice($topKeywords, 0, 18);

        $competitionLevel = match (true) {
            $activeCount >= 25 => 'High',
            $activeCount >= 8 => 'Moderate',
            default => 'Low',
        };

        return [
            'category_name' => $category !== null ? $category->name : 'Marketplace Services',
            'subcategory_name' => $subcategory?->name,
            'active_gigs_count' => $activeCount,
            'median_basic_price_cents' => $median,
            'q1_price_cents' => $q1,
            'q3_price_cents' => $q3,
            'iqr_price_cents' => $iqr,
            'avg_delivery_days' => $avgDelivery,
            'avg_ranking_score' => $avgRanking,
            'recent_orders_90d' => $recentOrders90d,
            'competition_level' => $competitionLevel,
            'top_keywords' => $topKeywords,
        ];
    }

    /**
     * Evaluate any Gig blueprint with our deterministic 7-pillar mathematical model.
     *
     * @param  array<string, mixed>  $blueprint
     * @param  array{has_image: bool, width: int|null, height: int|null, prompt: string|null, image_provider?: string|null}  $mediaMeta
     * @return array{
     *     total: float,
     *     grade: string,
     *     readiness_label: string,
     *     pillars: array<string, array{key: string, label: string, weight: float, score: float, weighted_points: float, metrics: array<string, mixed>}>,
     *     market_benchmark: array<string, mixed>,
     *     predicted_ranking_score: float,
     *     improvements: list<array{pillar: string, impact_points: float, title: string, action: string}>,
     *     computed_at: string
     * }
     */
    public function evaluate(array $blueprint, array $mediaMeta = ['has_image' => false, 'width' => null, 'height' => null, 'prompt' => null]): array
    {
        $categoryId = isset($blueprint['category_id']) && is_numeric($blueprint['category_id']) ? (int) $blueprint['category_id'] : null;
        $subcategoryId = isset($blueprint['subcategory_id']) && is_numeric($blueprint['subcategory_id']) ? (int) $blueprint['subcategory_id'] : null;
        $market = $this->marketSnapshot($categoryId, $subcategoryId);

        $title = trim((string) ($blueprint['title'] ?? ''));
        /** @var list<string> $tags */
        $tags = array_values(array_filter(array_map(
            fn ($t): string => is_string($t) ? trim($t) : '',
            is_array($blueprint['tags'] ?? null) ? $blueprint['tags'] : [],
        )));
        $descHtml = (string) ($blueprint['description_html'] ?? '');
        $descText = $this->sanitizer->toPlainText($descHtml);
        $packages = is_array($blueprint['packages'] ?? null) ? $blueprint['packages'] : [];
        $extras = is_array($blueprint['extras'] ?? null) ? $blueprint['extras'] : [];
        $faqs = is_array($blueprint['faqs'] ?? null) ? $blueprint['faqs'] : [];
        $requirements = is_array($blueprint['requirements'] ?? null) ? $blueprint['requirements'] : [];

        $improvements = [];

        // ------------------------------------------------------------------
        // PILLAR 1: SEO & Discoverability (20%)
        // ------------------------------------------------------------------
        $titleLen = mb_strlen($title);
        $hasIWill = str_starts_with($title, 'I will ');
        // Gaussian peak at 58 chars, sigma = 16 chars
        $lengthGaussian = $titleLen >= 15 ? exp(-pow($titleLen - 58, 2) / (2 * pow(16, 2))) : max(0.0, $titleLen / 30.0);
        $prefixScore = $hasIWill ? 1.0 : 0.35;

        $draftTokens = array_values(array_unique(array_merge(
            $this->tokenize($title),
            $this->tokenize(implode(' ', $tags)),
        )));
        $marketTokens = $market['top_keywords'];
        $overlapCount = count(array_intersect($draftTokens, $marketTokens));
        $keywordAlignment = $marketTokens !== []
            ? min(1.0, ($overlapCount + 1.0) / min(5.0, max(2.0, count($marketTokens) * 0.35)))
            : ($draftTokens !== [] ? 0.80 : 0.20);

        $validTagsCount = count(array_filter($tags, fn (string $t): bool => mb_strlen($t) >= 2 && mb_strlen($t) <= 20));
        $tagDensity = min(1.0, $validTagsCount / 5.0);

        // Penalty for excessive ALL CAPS words or spammy punctuation
        $allCapsWords = preg_match_all('/\b[A-Z]{4,}\b/', $title);
        $spamPenalty = min(0.25, (($allCapsWords ?: 0) * 0.08) + (substr_count($title, '!') * 0.08));

        $seoRaw = max(0.0, min(100.0, round(
            (($lengthGaussian * 0.30) + ($prefixScore * 0.15) + ($keywordAlignment * 0.30) + ($tagDensity * 0.25) - $spamPenalty) * 100.0,
            2,
        )));

        if ($titleLen < 42 || $titleLen > 76) {
            $improvements[] = [
                'pillar' => 'seo',
                'impact_points' => 2.4,
                'title' => 'Optimize SEO Title Length',
                'action' => "Target 48–72 characters (currently {$titleLen} chars) with high-intent buyer keywords right after \"I will\".",
            ];
        }
        if ($validTagsCount < 5) {
            $improvements[] = [
                'pillar' => 'seo',
                'impact_points' => round((5 - $validTagsCount) * 1.0, 1),
                'title' => 'Fill All 5 Search Tags',
                'action' => 'Add '.(5 - $validTagsCount)." more clean keyword tags matching {$market['category_name']} buyer searches.",
            ];
        }

        // ------------------------------------------------------------------
        // PILLAR 2: Pricing Competitiveness & Tier Architecture (20%)
        // ------------------------------------------------------------------
        $basicPrice = $this->pkgPriceCents($packages['basic'] ?? null);
        $standardPrice = $this->pkgPriceCents($packages['standard'] ?? null);
        $premiumPrice = $this->pkgPriceCents($packages['premium'] ?? null);

        $robustZ = ($basicPrice - $market['median_basic_price_cents']) / max(1500.0, (float) $market['iqr_price_cents']);
        // Gaussian market-fit curve centered slightly below/at median (sweet spot z in [-0.7, +0.9])
        $marketFit = $basicPrice >= 500 ? exp(-0.22 * pow($robustZ, 2)) : 0.10;

        $monotonic = $basicPrice >= 500 && $standardPrice > $basicPrice && $premiumPrice > $standardPrice;
        $ratio1 = $basicPrice > 0 ? ($standardPrice / $basicPrice) : 0.0;
        $ratio2 = $standardPrice > 0 ? ($premiumPrice / $standardPrice) : 0.0;

        $elasticity1 = ($ratio1 >= 1.4 && $ratio1 <= 3.5) ? 1.0 : ($ratio1 > 1.0 ? 0.65 : 0.15);
        $elasticity2 = ($ratio2 >= 1.4 && $ratio2 <= 3.5) ? 1.0 : ($ratio2 > 1.0 ? 0.65 : 0.15);
        $ladderScore = $monotonic ? (($elasticity1 + $elasticity2) / 2.0) : 0.25;

        // Check revision / delivery differentiation across tiers
        $bDel = (int) (($packages['basic']['delivery_days'] ?? 3));
        $sDel = (int) (($packages['standard']['delivery_days'] ?? 5));
        $pDel = (int) (($packages['premium']['delivery_days'] ?? 7));
        $bRev = $packages['basic']['revisions'] ?? 1;
        $pRev = $packages['premium']['revisions'] ?? null;
        $tierDiff = (($sDel >= $bDel && $pDel >= $sDel) ? 0.5 : 0.25)
            + (($pRev === null || (int) $pRev > (int) $bRev) ? 0.5 : 0.25);

        $pricingRaw = max(0.0, min(100.0, round(
            (($marketFit * 0.40) + ($ladderScore * 0.40) + ($tierDiff * 0.20)) * 100.0,
            2,
        )));

        if (! $monotonic) {
            $improvements[] = [
                'pillar' => 'pricing',
                'impact_points' => 6.0,
                'title' => 'Fix Monotonic Price Ladder',
                'action' => 'Ensure Basic < Standard < Premium pricing with 1.6×–2.8× value jumps between tiers.',
            ];
        } elseif (abs($robustZ) > 1.6) {
            $medianDollars = (int) round($market['median_basic_price_cents'] / 100);
            $improvements[] = [
                'pillar' => 'pricing',
                'impact_points' => 3.2,
                'title' => 'Align Entry Price to Category Median',
                'action' => "Category median starting price is \${$medianDollars}. Positioning closer to the market IQR maximizes conversion velocity.",
            ];
        }

        // ------------------------------------------------------------------
        // PILLAR 3: Conversion Copy & Readability (15%)
        // ------------------------------------------------------------------
        $words = preg_split('/\s+/u', trim($descText), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $wordCount = count($words);
        $sentences = max(1, preg_match_all('/[.!?]+(?:\s|$)/', $descText) ?: 1);
        $syllables = max($wordCount, array_sum(array_map($this->countSyllables(...), $words)));

        // Flesch-Kincaid Grade Level (ideal B2B/B2C international clarity: 7.0 – 11.5)
        $fkGrade = $wordCount > 0
            ? round((0.39 * ($wordCount / $sentences)) + (11.8 * ($syllables / max(1, $wordCount))) - 15.59, 1)
            : 0.0;
        $fkGradeClamped = max(1.0, min(18.0, $fkGrade));
        $readabilityNorm = $wordCount >= 40
            ? exp(-pow($fkGradeClamped - 9.2, 2) / (2 * pow(4.2, 2)))
            : 0.25;

        // Word count optimality (sweet spot 150–420 words)
        $wordOptimality = match (true) {
            $wordCount >= 150 && $wordCount <= 420 => 1.0,
            $wordCount >= 90 && $wordCount < 150 => 0.65 + (($wordCount - 90) / 60.0) * 0.35,
            $wordCount > 420 && $wordCount <= 700 => max(0.65, 1.0 - (($wordCount - 420) / 560.0)),
            $wordCount >= 40 => 0.45,
            default => 0.15,
        };

        $hasLists = str_contains($descHtml, '<li');
        $hasHeadings = str_contains($descHtml, '<h3') || str_contains($descHtml, '<h4') || str_contains($descHtml, '<strong');
        $structureNorm = ($hasLists ? 0.55 : 0.15) + ($hasHeadings ? 0.45 : 0.15);

        $copyRaw = max(0.0, min(100.0, round(
            (($wordOptimality * 0.40) + ($readabilityNorm * 0.30) + ($structureNorm * 0.30)) * 100.0,
            2,
        )));

        if ($wordCount < 140) {
            $improvements[] = [
                'pillar' => 'copy',
                'impact_points' => 2.8,
                'title' => 'Expand Conversion Description',
                'action' => "Expand description to 160–350 words (currently {$wordCount} words) detailing deliverables, workflow, and why buyers choose you.",
            ];
        }
        if (! $hasLists) {
            $improvements[] = [
                'pillar' => 'copy',
                'impact_points' => 1.8,
                'title' => 'Add Bullet-Point Deliverables',
                'action' => 'Use scannable bullet lists for deliverables so international buyers can evaluate scope in under 10 seconds.',
            ];
        }

        // ------------------------------------------------------------------
        // PILLAR 4: Offer Completeness & Upsell Value (15%)
        // ------------------------------------------------------------------
        $activeTiers = 0;
        $tierDescs = [];
        foreach (['basic', 'standard', 'premium'] as $tKey) {
            $tier = $packages[$tKey] ?? null;
            if (is_array($tier) && ! empty($tier['name']) && ! empty($tier['description']) && $this->pkgPriceCents($tier) >= 500) {
                $activeTiers++;
                $tierDescs[] = strtolower(trim((string) $tier['description']));
            }
        }
        $tiersNorm = $activeTiers / 3.0;
        $distinctDescNorm = count(array_unique($tierDescs)) >= 3 ? 1.0 : (count(array_unique($tierDescs)) / 3.0);

        $validExtras = array_filter($extras, fn ($e): bool => is_array($e) && ! empty($e['title']) && (int) ($e['price_dollars'] ?? 0) >= 5);
        $extrasCount = count($validExtras);
        $extrasTotalCents = array_sum(array_map(fn ($e): int => (int) ($e['price_dollars'] ?? 0) * 100, $validExtras));
        $upsellRatio = $basicPrice > 0 ? ($extrasTotalCents / $basicPrice) : 0.0;
        $extrasNorm = $extrasCount >= 2
            ? ($upsellRatio >= 0.20 && $upsellRatio <= 2.50 ? 1.0 : 0.80)
            : ($extrasCount === 1 ? 0.55 : 0.15);

        $slaNorm = ($bDel >= 1 && $bDel <= 14 && $pDel <= 45) ? 1.0 : 0.65;

        $offerRaw = max(0.0, min(100.0, round(
            (($tiersNorm * 0.45) + ($distinctDescNorm * 0.20) + ($extrasNorm * 0.25) + ($slaNorm * 0.10)) * 100.0,
            2,
        )));

        if ($extrasCount < 2) {
            $improvements[] = [
                'pillar' => 'offer',
                'impact_points' => 2.1,
                'title' => 'Add High-Margin Gig Extras',
                'action' => 'Include at least 2 strategic add-ons (e.g. Extra Fast Delivery + Source Files) to lift average order value by 20–35%.',
            ];
        }

        // ------------------------------------------------------------------
        // PILLAR 5: Buyer Friction & Trust Readiness (10%)
        // ------------------------------------------------------------------
        $substantiveFaqs = count(array_filter(
            $faqs,
            fn ($f): bool => is_array($f) && mb_strlen(trim((string) ($f['question'] ?? ''))) >= 10 && mb_strlen(trim((string) ($f['answer'] ?? ''))) >= 35,
        ));
        $faqNorm = min(1.0, $substantiveFaqs / 4.0);

        $validReqs = count(array_filter(
            $requirements,
            fn ($r): bool => is_array($r) && mb_strlen(trim((string) ($r['question'] ?? ''))) >= 10,
        ));
        $reqNorm = match (true) {
            $validReqs >= 2 && $validReqs <= 5 => 1.0,
            $validReqs === 1 => 0.70,
            $validReqs > 5 => 0.80,
            default => 0.10,
        };

        $trustRaw = max(0.0, min(100.0, round((($faqNorm * 0.55) + ($reqNorm * 0.45)) * 100.0, 2)));

        if ($substantiveFaqs < 4) {
            $improvements[] = [
                'pillar' => 'trust',
                'impact_points' => round((4 - $substantiveFaqs) * 0.55, 1),
                'title' => 'Strengthen Pre-Purchase FAQs',
                'action' => 'Add at least 4 thorough FAQs answering scope, revisions, ownership, and turnaround to lower buyer hesitation.',
            ];
        }
        if ($validReqs < 2) {
            $improvements[] = [
                'pillar' => 'trust',
                'impact_points' => 1.5,
                'title' => 'Add Buyer Intake Requirements',
                'action' => 'Define 2–4 structured intake questions so orders start cleanly with zero scope ambiguity.',
            ];
        }

        // ------------------------------------------------------------------
        // PILLAR 6: Visual Merchandising & Media (10%)
        // ------------------------------------------------------------------
        $hasImage = $mediaMeta['has_image'];
        $imgW = $mediaMeta['width'] ?? null;
        $imgH = $mediaMeta['height'] ?? null;
        $highRes = $hasImage && $imgW !== null && $imgH !== null && $imgW >= 1200 && $imgH >= 700;
        $minRes = $hasImage && $imgW !== null && $imgH !== null && $imgW >= 712 && $imgH >= 430;
        $hasPrompt = is_string($mediaMeta['prompt'] ?? null) && mb_strlen(trim($mediaMeta['prompt'])) >= 20;
        $imageProvider = is_string($mediaMeta['image_provider'] ?? null) ? $mediaMeta['image_provider'] : null;
        $isRealAiImage = $imageProvider === 'openrouter_ai';

        $mediaRaw = 0.0;
        if ($hasImage) {
            $mediaRaw += 55.0;
            $mediaRaw += $highRes ? 30.0 : ($minRes ? 20.0 : 5.0);
            $mediaRaw += $isRealAiImage ? 15.0 : ($hasPrompt ? 12.0 : 8.0);
        } else {
            $improvements[] = [
                'pillar' => 'media',
                'impact_points' => 8.5,
                'title' => 'Generate or Attach a 1280×769 AI Thumbnail',
                'action' => 'Visual thumbnails drive 60%+ of marketplace CTR. Use the Voice AI Thumbnail Studio to generate a custom 1280×769 cover.',
            ];
        }

        // ------------------------------------------------------------------
        // PILLAR 7: Mitlance 6-Pillar Ranking Forecast & Market Opportunity (10%)
        // ------------------------------------------------------------------
        $rankRules = PlatformSetting::gigRankingRules();
        // Mirrors GigRankingService quality pillar exactly
        $qualityPts = ($activeTiers >= 3 ? 0.22 : 0.10)
            + ($hasImage ? 0.16 : 0.0)
            + ($substantiveFaqs >= 2 ? 0.14 : ($substantiveFaqs === 1 ? 0.07 : 0.0))
            + ($validTagsCount >= 3 ? 0.12 : ($validTagsCount >= 1 ? 0.06 : 0.0))
            + (mb_strlen($descText) >= 250 ? 0.10 : (mb_strlen($descText) >= 100 ? 0.05 : 0.0))
            + ($validReqs >= 1 ? 0.06 : 0.0)
            + ($highRes ? 0.10 : 0.0);
        $qualityNorm = min(1.0, $qualityPts / 0.90);

        $opportunityNorm = match ($market['competition_level']) {
            'Low' => 0.96,
            'Moderate' => 0.84,
            default => 0.72,
        };
        $rankFitRaw = max(0.0, min(100.0, round((($qualityNorm * 0.65) + ($opportunityNorm * 0.35)) * 100.0, 2)));

        // Forecasted day-1 Mitlance Launch Ranking Score (with new-gig honeymoon boost + predicted quality)
        $predictedRanking = round(min(98.0, max(35.0, (
            (0.68 * $rankRules['rating_weight'])
            + (0.95 * $rankRules['reliability_weight'])
            + (0.48 * $rankRules['conversion_weight'])
            + (0.42 * $rankRules['authority_weight'])
            + ($qualityNorm * $rankRules['quality_weight'])
            + (0.92 * $rankRules['freshness_weight'])
        ))), 2);

        // Composite Weighted Score
        $pillars = [
            'seo' => [
                'key' => 'seo',
                'label' => 'SEO & Discoverability',
                'weight' => self::WEIGHTS['seo'],
                'score' => $seoRaw,
                'weighted_points' => round($seoRaw * self::WEIGHTS['seo'], 2),
                'metrics' => [
                    'title_length' => $titleLen,
                    'canonical_prefix' => $hasIWill,
                    'keyword_overlap' => $overlapCount,
                    'tags_count' => $validTagsCount,
                ],
            ],
            'pricing' => [
                'key' => 'pricing',
                'label' => 'Pricing & Tier Elasticity',
                'weight' => self::WEIGHTS['pricing'],
                'score' => $pricingRaw,
                'weighted_points' => round($pricingRaw * self::WEIGHTS['pricing'], 2),
                'metrics' => [
                    'basic_price_cents' => $basicPrice,
                    'standard_price_cents' => $standardPrice,
                    'premium_price_cents' => $premiumPrice,
                    'market_median_cents' => $market['median_basic_price_cents'],
                    'robust_z_score' => round($robustZ, 2),
                    'monotonic_ladder' => $monotonic,
                ],
            ],
            'copy' => [
                'key' => 'copy',
                'label' => 'Conversion Copy & Readability',
                'weight' => self::WEIGHTS['copy'],
                'score' => $copyRaw,
                'weighted_points' => round($copyRaw * self::WEIGHTS['copy'], 2),
                'metrics' => [
                    'word_count' => $wordCount,
                    'flesch_kincaid_grade' => $fkGradeClamped,
                    'has_structured_lists' => $hasLists,
                    'has_headings' => $hasHeadings,
                ],
            ],
            'offer' => [
                'key' => 'offer',
                'label' => 'Offer Scope & Upsell Value',
                'weight' => self::WEIGHTS['offer'],
                'score' => $offerRaw,
                'weighted_points' => round($offerRaw * self::WEIGHTS['offer'], 2),
                'metrics' => [
                    'active_tiers' => $activeTiers,
                    'extras_count' => $extrasCount,
                    'upsell_ratio' => round($upsellRatio, 2),
                ],
            ],
            'trust' => [
                'key' => 'trust',
                'label' => 'Buyer Trust & Intake Clarity',
                'weight' => self::WEIGHTS['trust'],
                'score' => $trustRaw,
                'weighted_points' => round($trustRaw * self::WEIGHTS['trust'], 2),
                'metrics' => [
                    'faqs_count' => $substantiveFaqs,
                    'requirements_count' => $validReqs,
                ],
            ],
            'media' => [
                'key' => 'media',
                'label' => 'Visual Merchandising',
                'weight' => self::WEIGHTS['media'],
                'score' => $mediaRaw,
                'weighted_points' => round($mediaRaw * self::WEIGHTS['media'], 2),
                'metrics' => [
                    'has_image' => $hasImage,
                    'width' => $imgW,
                    'height' => $imgH,
                    'high_res_verified' => $highRes,
                    'image_provider' => $imageProvider,
                ],
            ],
            'ranking_fit' => [
                'key' => 'ranking_fit',
                'label' => 'Mitlance Ranking Forecast',
                'weight' => self::WEIGHTS['ranking_fit'],
                'score' => $rankFitRaw,
                'weighted_points' => round($rankFitRaw * self::WEIGHTS['ranking_fit'], 2),
                'metrics' => [
                    'predicted_launch_rank_score' => $predictedRanking,
                    'competition_level' => $market['competition_level'],
                ],
            ],
        ];

        $total = round(min(100.0, max(0.0, array_sum(array_column($pillars, 'weighted_points')))), 2);
        $grade = $this->gradeFor($total);
        $readiness = match (true) {
            $total >= 90.0 => 'Elite Launch-Ready Blueprint',
            $total >= 80.0 => 'High-Converting Marketplace Draft',
            $total >= 70.0 => 'Solid Draft — Minor Polish Suggested',
            $total >= 58.0 => 'Needs Targeted Optimization',
            default => 'Incomplete Draft',
        };

        usort($improvements, fn (array $a, array $b): int => $b['impact_points'] <=> $a['impact_points']);

        return [
            'total' => $total,
            'grade' => $grade,
            'readiness_label' => $readiness,
            'pillars' => $pillars,
            'market_benchmark' => $market,
            'predicted_ranking_score' => $predictedRanking,
            'improvements' => array_slice($improvements, 0, 5),
            'computed_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Deterministic side-by-side mathematical comparison between Candidate A and Candidate B.
     *
     * @param  array<string, mixed>  $evalA
     * @param  array<string, mixed>  $evalB
     * @return array{
     *     winner: 'A'|'B'|'tie',
     *     score_delta: float,
     *     ranking_forecast_delta: float,
     *     pillar_deltas: list<array{key: string, label: string, weight: float, score_a: float, score_b: float, delta: float, winner: 'A'|'B'|'tie'}>,
     *     verdict_summary: string,
     *     reasons: list<string>
     * }
     */
    public function compare(array $evalA, array $evalB): array
    {
        $scoreA = (float) ($evalA['total'] ?? 0.0);
        $scoreB = (float) ($evalB['total'] ?? 0.0);
        $delta = round($scoreB - $scoreA, 2);

        $winner = match (true) {
            $delta > 0.25 => 'B',
            $delta < -0.25 => 'A',
            default => 'tie',
        };

        $pillarsA = is_array($evalA['pillars'] ?? null) ? $evalA['pillars'] : [];
        $pillarsB = is_array($evalB['pillars'] ?? null) ? $evalB['pillars'] : [];

        $pillarDeltas = [];
        foreach (array_keys(self::WEIGHTS) as $key) {
            $pA = is_array($pillarsA[$key] ?? null) ? $pillarsA[$key] : ['label' => $key, 'weight' => self::WEIGHTS[$key], 'score' => 0.0];
            $pB = is_array($pillarsB[$key] ?? null) ? $pillarsB[$key] : ['label' => $key, 'weight' => self::WEIGHTS[$key], 'score' => 0.0];
            $sA = round((float) ($pA['score'] ?? 0.0), 2);
            $sB = round((float) ($pB['score'] ?? 0.0), 2);
            $d = round($sB - $sA, 2);

            $pillarDeltas[] = [
                'key' => $key,
                'label' => (string) ($pB['label'] ?? $pA['label'] ?? $key),
                'weight' => (float) ($pB['weight'] ?? self::WEIGHTS[$key]),
                'score_a' => $sA,
                'score_b' => $sB,
                'delta' => $d,
                'winner' => $d > 0.25 ? 'B' : ($d < -0.25 ? 'A' : 'tie'),
            ];
        }

        // Rank strongest differentiators for transparent mathematical explanation
        $sortedByAbs = $pillarDeltas;
        usort($sortedByAbs, fn (array $x, array $y): int => abs($y['delta']) <=> abs($x['delta']));

        $reasons = [];
        foreach (array_slice($sortedByAbs, 0, 3) as $row) {
            if (abs($row['delta']) < 0.5) {
                continue;
            }
            $lead = $row['delta'] > 0 ? 'Candidate B' : 'Candidate A';
            $pts = number_format(abs($row['delta']), 1);
            $reasons[] = "{$lead} leads in {$row['label']} by +{$pts} pts ({$row['score_a']} vs {$row['score_b']}).";
        }

        if ($reasons === []) {
            $reasons[] = 'Both drafts achieve nearly identical mathematical scores across all 7 Mitlance pillars.';
        }

        $verdict = match ($winner) {
            'B' => 'Candidate B outperforms Candidate A by +'.number_format(abs($delta), 2).' pts overall.',
            'A' => 'Candidate A outperforms Candidate B by +'.number_format(abs($delta), 2).' pts overall.',
            default => 'Both candidates are statistically tied within ±0.25 pts.',
        };

        $rankDelta = round(
            (float) ($evalB['predicted_ranking_score'] ?? 0.0) - (float) ($evalA['predicted_ranking_score'] ?? 0.0),
            2,
        );

        return [
            'winner' => $winner,
            'score_delta' => $delta,
            'ranking_forecast_delta' => $rankDelta,
            'pillar_deltas' => $pillarDeltas,
            'verdict_summary' => $verdict,
            'reasons' => $reasons,
        ];
    }

    /**
     * Convert an existing seller Gig model into the standard Blueprint shape for scoring & AI upgrade comparison.
     *
     * @return array{blueprint: array<string, mixed>, media_meta: array{has_image: bool, width: int|null, height: int|null, prompt: string|null}}
     */
    public function blueprintFromGig(Gig $gig): array
    {
        $gig->loadMissing(['packages', 'extras', 'faqs', 'requirements', 'tags', 'media']);

        $pkgs = [];
        foreach (['basic', 'standard', 'premium'] as $tier) {
            /** @var GigPackage|null $pkg */
            $pkg = $gig->packages->first(fn (GigPackage $p): bool => $p->tier->value === $tier && $p->is_active);
            if ($pkg !== null) {
                $pkgs[$tier] = [
                    'name' => $pkg->name,
                    'description' => $pkg->description,
                    'delivery_days' => $pkg->delivery_days,
                    'revisions' => $pkg->revisions,
                    'price_dollars' => (int) round($pkg->price_cents / 100),
                    'features' => $pkg->features ?? [],
                ];
            }
        }

        $cover = $gig->media->firstWhere('type', GigMediaType::Image);

        return [
            'blueprint' => [
                'title' => $gig->title,
                'category_id' => $gig->category_id,
                'subcategory_id' => $gig->subcategory_id,
                'service_type_id' => $gig->service_type_id,
                'tags' => $gig->tags->pluck('tag')->values()->all(),
                'has_three_packages' => $gig->has_three_packages,
                'packages' => $pkgs,
                'extras' => $gig->extras->map(fn ($e) => [
                    'type' => $e->type->value,
                    'title' => $e->title,
                    'description' => $e->description ?? '',
                    'price_dollars' => (int) round($e->price_cents / 100),
                    'extra_days' => $e->extra_days,
                ])->values()->all(),
                'description_html' => $gig->description_html ?? '',
                'faqs' => $gig->faqs->map(fn ($f) => [
                    'question' => $f->question,
                    'answer' => $f->answer,
                ])->values()->all(),
                'requirements' => $gig->requirements->map(fn ($r) => [
                    'question' => $r->question,
                    'type' => $r->type->value,
                    'options' => $r->options ?? [],
                    'allow_multiple' => $r->allow_multiple,
                    'is_required' => $r->is_required,
                ])->values()->all(),
            ],
            'media_meta' => [
                'has_image' => $cover !== null,
                'width' => $cover?->width,
                'height' => $cover?->height,
                'prompt' => null,
            ],
        ];
    }

    public function gradeFor(float $score): string
    {
        return match (true) {
            $score >= 92.0 => 'A+',
            $score >= 85.0 => 'A',
            $score >= 78.0 => 'B+',
            $score >= 70.0 => 'B',
            $score >= 58.0 => 'C',
            default => 'D',
        };
    }

    /**
     * @param  list<int>  $sorted
     */
    private function percentile(array $sorted, float $p): int
    {
        $n = count($sorted);
        if ($n === 0) {
            return 5000;
        }
        $idx = ($n - 1) * $p;
        $lo = (int) floor($idx);
        $hi = (int) ceil($idx);
        if ($lo === $hi) {
            return $sorted[$lo];
        }

        return (int) round($sorted[$lo] + ($sorted[$hi] - $sorted[$lo]) * ($idx - $lo));
    }

    private function pkgPriceCents(mixed $tier): int
    {
        if (! is_array($tier)) {
            return 0;
        }
        if (isset($tier['price_cents']) && is_numeric($tier['price_cents'])) {
            return (int) $tier['price_cents'];
        }

        return isset($tier['price_dollars']) && is_numeric($tier['price_dollars'])
            ? (int) round(((float) $tier['price_dollars']) * 100)
            : 0;
    }

    /**
     * @return list<string>
     */
    private function tokenize(string $text): array
    {
        $stop = ['i', 'will', 'for', 'your', 'and', 'with', 'the', 'to', 'a', 'an', 'in', 'of', 'on', 'or', 'by', 'using', 'you'];
        $clean = strtolower(preg_replace('/[^a-zA-Z0-9\s]+/', ' ', $text) ?? '');
        $parts = preg_split('/\s+/', trim($clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter(
            $parts,
            fn (string $w): bool => strlen($w) >= 2 && ! in_array($w, $stop, true),
        )));
    }

    private function countSyllables(string $word): int
    {
        $clean = strtolower(preg_replace('/[^a-z]/', '', $word) ?? '');
        if (strlen($clean) <= 3) {
            return 1;
        }
        $clean = preg_replace('/(?:[^laeiouy]es|ed|[^laeiouy]e)$/', '', $clean) ?? $clean;
        $clean = preg_replace('/^y/', '', $clean) ?? $clean;
        $matches = preg_match_all('/[aeiouy]{1,2}/', $clean);

        return max(1, (int) ($matches ?: 1));
    }
}
