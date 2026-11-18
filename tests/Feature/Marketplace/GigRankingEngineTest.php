<?php

use App\Enums\GigMediaType;
use App\Enums\GigPackageTier;
use App\Enums\GigStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\SellerLevel;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigFaq;
use App\Models\GigMedia;
use App\Models\GigPackage;
use App\Models\GigRequirement;
use App\Models\GigTag;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\Ranking\GigRankingService;
use Database\Seeders\ReferenceDataSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
});

/**
 * Helper to create a seller + profile + active gig with configurable richness.
 *
 * @param  array<string, mixed>  $sellerOverrides
 * @param  array<string, mixed>  $profileOverrides
 * @param  array<string, mixed>  $gigOverrides
 * @return array{0: User, 1: Gig}
 */
function makeRankedGig(
    array $sellerOverrides = [],
    array $profileOverrides = [],
    array $gigOverrides = [],
    bool $richCompleteness = true,
): array {
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    $seller = User::factory()->seller()->create(array_merge([
        'status' => 'active',
        'country_code' => 'US',
        'last_seen_at' => now(),
    ], $sellerOverrides));

    $profile = SellerProfile::query()->updateOrCreate(
        ['user_id' => $seller->id],
        [
            'display_name' => $seller->name,
            'tagline' => 'Principal Distributed Systems Engineer',
            'bio' => 'Building resilient marketplace architectures.',
            'languages' => [['language' => 'English', 'level' => 'Native']],
            'education' => [],
            'certifications' => [],
            'portfolio_urls' => [],
            'onboarding_step' => 4,
        ],
    );

    $profile->forceFill(array_merge([
        'onboarding_completed_at' => now(),
        'level' => SellerLevel::New,
        'completion_rate' => 100.0,
        'on_time_rate' => 100.0,
        'rating_avg' => 4.9,
        'reviews_count' => 25,
        'is_pro_verified' => false,
    ], $profileOverrides))->save();

    $description = $richCompleteness
        ? str_repeat('Production-grade Laravel and React engineering with full automated testing, CI/CD, and clean architecture. ', 4)
        : 'Short gig summary.';

    $gig = Gig::factory()->active()->create(array_merge([
        'user_id' => $seller->id,
        'category_id' => $cat->id,
        'subcategory_id' => $sub->id,
        'has_three_packages' => $richCompleteness,
        'description_text' => $description,
        'description_html' => '<p>'.$description.'</p>',
        'min_price_cents' => 8000,
        'impressions_count' => 200,
        'clicks_count' => 24,
        'orders_count' => 12,
        'published_at' => now()->subDays(20),
    ], $gigOverrides));

    $tiers = $richCompleteness
        ? [GigPackageTier::Basic, GigPackageTier::Standard, GigPackageTier::Premium]
        : [GigPackageTier::Basic];

    foreach ($tiers as $idx => $tier) {
        GigPackage::query()->create([
            'gig_id' => $gig->id,
            'tier' => $tier,
            'name' => $tier->label(),
            'description' => 'Deliverable package',
            'delivery_days' => 2 + $idx,
            'revisions' => 2,
            'price_cents' => 8000 * ($idx + 1),
            'features' => ['source_code' => true],
            'is_active' => true,
        ]);
    }

    if ($richCompleteness) {
        for ($i = 0; $i < 3; $i++) {
            GigMedia::query()->create([
                'gig_id' => $gig->id,
                'type' => GigMediaType::Image,
                'disk' => 'public',
                'path' => "gigs/demo/sample-{$i}.jpg",
                'thumbnail_path' => "gigs/demo/sample-{$i}.jpg",
                'original_name' => "sample-{$i}.jpg",
                'mime_type' => 'image/jpeg',
                'size_bytes' => 1024,
                'width' => 1280,
                'height' => 769,
                'sort_order' => $i,
            ]);
        }

        GigMedia::query()->create([
            'gig_id' => $gig->id,
            'type' => GigMediaType::Pdf,
            'disk' => 'public',
            'path' => 'gigs/demo/case-study.pdf',
            'original_name' => 'case-study.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 2048,
            'sort_order' => 3,
        ]);

        foreach (['laravel', 'react', 'saas'] as $tag) {
            GigTag::query()->create([
                'gig_id' => $gig->id,
                'tag' => $tag,
                'slug' => $tag,
            ]);
        }

        for ($f = 0; $f < 2; $f++) {
            GigFaq::query()->create([
                'gig_id' => $gig->id,
                'question' => "Question {$f}?",
                'answer' => "Detailed answer {$f}.",
                'sort_order' => $f,
            ]);
        }

        GigRequirement::query()->create([
            'gig_id' => $gig->id,
            'question' => 'Please share your repository access and specs.',
            'type' => 'free_text',
            'is_required' => true,
            'sort_order' => 0,
        ]);
    }

    return [$seller, $gig];
}

test('6-pillar ranking engine scores Bayesian confidence, honeymoon discovery boost, and active queue load penalty accurately', function () {
    $service = app(GigRankingService::class);

    // High-authority Top Rated Pro seller with strong funnel conversion & rich listing
    [, $eliteGig] = makeRankedGig(
        profileOverrides: [
            'level' => SellerLevel::TopRated,
            'is_pro_verified' => true,
            'rating_avg' => 4.98,
            'reviews_count' => 120,
            'completion_rate' => 99.0,
            'on_time_rate' => 99.0,
        ],
        gigOverrides: [
            'impressions_count' => 500,
            'clicks_count' => 60,
            'orders_count' => 25,
            'published_at' => now()->subDays(30),
        ],
        richCompleteness: true,
    );

    // Low-completeness gig with poor reliability and weak funnel
    [, $weakGig] = makeRankedGig(
        profileOverrides: [
            'level' => SellerLevel::New,
            'is_pro_verified' => false,
            'rating_avg' => 3.5,
            'reviews_count' => 4,
            'completion_rate' => 70.0,
            'on_time_rate' => 68.0,
        ],
        gigOverrides: [
            'impressions_count' => 400,
            'clicks_count' => 4,
            'orders_count' => 0,
            'published_at' => now()->subDays(45),
        ],
        richCompleteness: false,
    );

    $eliteRanked = $service->recomputeGig($eliteGig);
    $weakRanked = $service->recomputeGig($weakGig);

    expect($eliteRanked->ranking_score)->toBeGreaterThan(80.0)
        ->and($weakRanked->ranking_score)->toBeLessThan(55.0)
        ->and($eliteRanked->ranking_score)->toBeGreaterThan($weakRanked->ranking_score)
        ->and((float) $eliteRanked->ranking_breakdown['pillars']['quality']['score'])->toBe(10.0)
        ->and($weakRanked->ranking_breakdown['optimization_tips'])->not->toBeEmpty();

    // Verify Honeymoon boost for brand new gig vs older gig with 0 orders
    [, $honeymoonGig] = makeRankedGig(
        gigOverrides: [
            'orders_count' => 0,
            'impressions_count' => 10,
            'clicks_count' => 1,
            'published_at' => now()->subDays(1),
        ],
    );
    [, $staleZeroOrderGig] = makeRankedGig(
        gigOverrides: [
            'orders_count' => 0,
            'impressions_count' => 10,
            'clicks_count' => 1,
            'published_at' => now()->subDays(40),
        ],
    );

    $honeymoonScored = $service->recomputeGig($honeymoonGig);
    $staleScored = $service->recomputeGig($staleZeroOrderGig);

    expect($honeymoonScored->ranking_breakdown['pillars']['freshness']['is_honeymoon'])->toBeTrue()
        ->and($staleScored->ranking_breakdown['pillars']['freshness']['is_honeymoon'])->toBeFalse()
        ->and($honeymoonScored->ranking_breakdown['pillars']['freshness']['score'])
        ->toBeGreaterThan($staleScored->ranking_breakdown['pillars']['freshness']['score']);

    // Verify Active Queue Saturation Penalty when a gig has > 5 active in-progress orders
    $buyer = User::factory()->create();
    for ($i = 0; $i < 9; $i++) {
        Order::query()->create([
            'order_number' => 'ORD-QUEUE-'.$i.'-'.uniqid(),
            'buyer_id' => $buyer->id,
            'seller_id' => $eliteGig->user_id,
            'gig_id' => $eliteGig->id,
            'package_tier' => GigPackageTier::Basic,
            'gig_title' => $eliteGig->title,
            'package_name' => 'Basic',
            'package_description' => 'Queue test',
            'unit_price_cents' => 8000,
            'extras_cents' => 0,
            'subtotal_cents' => 8000,
            'buyer_fee_cents' => 400,
            'seller_commission_cents' => 1600,
            'seller_net_cents' => 6400,
            'total_cents' => 8400,
            'currency' => 'USD',
            'delivery_days' => 3,
            'extra_days' => 0,
            'revisions_allowed' => 2,
            'revisions_used' => 0,
            'status' => OrderStatus::InProgress,
            'paid_at' => now(),
            'started_at' => now(),
            'due_at' => now()->addDays(3),
        ]);
    }

    $afterQueueGig = $service->recomputeGig($eliteGig->fresh());
    expect($afterQueueGig->ranking_breakdown['pillars']['freshness']['active_queue_orders'])->toBe(9)
        ->and($afterQueueGig->ranking_breakdown['pillars']['freshness']['queue_penalty'])->toBeGreaterThan(0.0);
});

test('gig detail view tracks session-deduplicated impressions and clicks while saved gig toggle updates saves_count and ranking', function () {
    [$seller, $gig] = makeRankedGig(
        sellerOverrides: ['username' => 'rank_telemetry_seller'],
        gigOverrides: [
            'impressions_count' => 0,
            'clicks_count' => 0,
            'orders_count' => 2,
        ],
    );

    $url = "/@{$seller->username}/{$gig->slug}";

    $this->get($url)->assertOk();
    $gig->refresh();
    expect($gig->impressions_count)->toBe(1)
        ->and($gig->clicks_count)->toBe(1);

    // Second hit in same session does not inflate impressions or clicks
    $this->get($url)->assertOk();
    $gig->refresh();
    expect($gig->impressions_count)->toBe(1)
        ->and($gig->clicks_count)->toBe(1);

    // Buyer saving the gig increments saves_count and recomputes ranking_score
    $buyer = User::factory()->create();
    $this->actingAs($buyer)
        ->postJson("/gigs/{$gig->id}/save")
        ->assertOk()
        ->assertJson(['saved' => true]);

    $gig->refresh();
    expect($gig->saves_count)->toBe(1)
        ->and($gig->ranked_at)->not->toBeNull();
});

test('recommended catalog search orders gigs by featured status, ranking score, live online boost, and keyword relevance', function () {
    $service = app(GigRankingService::class);

    [, $standardOfflineGig] = makeRankedGig(
        sellerOverrides: ['last_seen_at' => now()->subHours(5)],
        profileOverrides: ['level' => SellerLevel::Level1, 'rating_avg' => 4.4, 'reviews_count' => 8],
        gigOverrides: ['title' => 'I will build backend microservices', 'orders_count' => 5],
        richCompleteness: false,
    );

    [, $topOnlineGig] = makeRankedGig(
        sellerOverrides: ['last_seen_at' => now()],
        profileOverrides: ['level' => SellerLevel::TopRated, 'is_pro_verified' => true, 'rating_avg' => 5.0, 'reviews_count' => 95],
        gigOverrides: ['title' => 'I will architect enterprise Kubernetes clusters', 'orders_count' => 60],
        richCompleteness: true,
    );

    [, $featuredChoiceGig] = makeRankedGig(
        sellerOverrides: ['last_seen_at' => now()->subHours(2)],
        profileOverrides: ['level' => SellerLevel::Level2, 'rating_avg' => 4.8, 'reviews_count' => 30],
        gigOverrides: [
            'title' => 'I will design conversion SaaS interfaces',
            'orders_count' => 20,
            'is_featured' => true,
        ],
        richCompleteness: true,
    );

    $service->recomputeAll();

    // Default recommended sort puts Featured ("Mitlance's Choice") first, then Top Online gig, then Standard Offline gig
    $this->get('/gigs?sort=recommended')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('gigs/index')
            ->has('gigs', 3)
            ->where('gigs.0.id', $featuredChoiceGig->id)
            ->where('gigs.0.is_featured', true)
            ->where('gigs.1.id', $topOnlineGig->id)
            ->where('gigs.2.id', $standardOfflineGig->id)
        );

    // Trending sort also works cleanly
    $this->get('/gigs?sort=trending')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('gigs/index')
            ->has('gigs', 3)
            ->where('gigs.0.id', $featuredChoiceGig->id)
        );
});

test('admin can govern ranking algorithm weights, toggle Mitlances Choice featured badge, apply editorial boost, and run CLI recompute', function () {
    [, $gig] = makeRankedGig(
        gigOverrides: ['status' => GigStatus::Active, 'is_featured' => false, 'admin_boost_score' => 0],
    );

    $admin = User::factory()->staff(Role::SuperAdmin)->create();

    // 1. Toggle Mitlance's Choice & +10 editorial boost
    $this->actingAs($admin)
        ->post(route('admin.gigs.ranking', $gig->id), [
            'is_featured' => true,
            'admin_boost_score' => 10.5,
        ])
        ->assertRedirect();

    $gig->refresh();
    expect($gig->is_featured)->toBeTrue()
        ->and($gig->admin_boost_score)->toBe(10.5)
        ->and($gig->ranking_breakdown['tier_label'])->toBe("Mitlance's Choice");

    // 2. Update platform-wide ranking rules
    $this->actingAs($admin)
        ->put(route('admin.gigs.ranking-rules'), [
            'rating_weight' => 30,
            'reliability_weight' => 20,
            'conversion_weight' => 20,
            'authority_weight' => 10,
            'quality_weight' => 10,
            'freshness_weight' => 10,
            'bayesian_prior_weight' => 6,
            'bayesian_prior_mean' => 4.4,
            'honeymoon_days' => 21,
            'online_boost' => 6.0,
            'featured_boost' => 15.0,
        ])
        ->assertRedirect();

    expect(PlatformSetting::gigRankingRules()['rating_weight'])->toBe(30.0)
        ->and(PlatformSetting::gigRankingRules()['honeymoon_days'])->toBe(21);

    // 3. CLI command recomputes rankings cleanly
    $this->artisan('gigs:recompute-ranking')
        ->assertExitCode(0);
});

test('seller analytics studio renders funnel KPIs, 6-pillar breakdown, and optimization tips while enforcing seller RBAC', function () {
    [$seller, $gig] = makeRankedGig(
        gigOverrides: [
            'impressions_count' => 320,
            'clicks_count' => 32,
            'orders_count' => 8,
        ],
    );
    app(GigRankingService::class)->recomputeGig($gig);

    $buyerOnly = User::factory()->create();
    $this->actingAs($buyerOnly)
        ->get('/seller/analytics')
        ->assertForbidden();

    $this->actingAs($seller)
        ->get('/seller/analytics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('seller/analytics')
            ->where('summary.total_gigs', 1)
            ->where('summary.total_impressions', 320)
            ->where('summary.total_clicks', 32)
            ->where('summary.total_orders', 8)
            ->where('summary.overall_ctr_percent', 10)
            ->where('summary.overall_cvr_percent', 25)
            ->has('gigs', 1)
            ->where('gigs.0.id', $gig->id)
            ->has('gigs.0.ranking_breakdown.pillars')
            ->has('gigs.0.ranking_breakdown.optimization_tips')
        );

    $this->actingAs($seller)
        ->post(route('seller.analytics.refresh'))
        ->assertRedirect();
});
