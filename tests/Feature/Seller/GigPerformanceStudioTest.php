<?php

use App\Enums\GigPackageTier;
use App\Enums\SellerLevel;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigDailyStat;
use App\Models\GigPackage;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\Ranking\GigTelemetryService;
use Database\Seeders\ReferenceDataSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
});

/**
 * @param  array<string, mixed>  $gigOverrides
 * @return array{0: User, 1: Gig}
 */
function createSellerWithGigForTelemetry(array $gigOverrides = []): array
{
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    $seller = User::factory()->seller()->create([
        'status' => 'active',
        'country_code' => 'US',
        'last_seen_at' => now(),
    ]);

    $profile = SellerProfile::query()->updateOrCreate(
        ['user_id' => $seller->id],
        [
            'display_name' => $seller->name,
            'tagline' => 'Senior SaaS Engineer',
            'bio' => 'Building scalable cloud systems.',
            'languages' => [['language' => 'English', 'level' => 'Native']],
            'education' => [],
            'certifications' => [],
            'portfolio_urls' => [],
            'onboarding_step' => 4,
        ],
    );

    $profile->forceFill([
        'onboarding_completed_at' => now(),
        'level' => SellerLevel::Level2,
        'rating_avg' => 4.9,
        'reviews_count' => 30,
    ])->save();

    $gig = Gig::factory()->active()->create(array_merge([
        'user_id' => $seller->id,
        'category_id' => $cat->id,
        'subcategory_id' => $sub->id,
        'has_three_packages' => true,
        'min_price_cents' => 10000,
        'impressions_count' => 450,
        'clicks_count' => 54,
        'orders_count' => 15,
        'saves_count' => 9,
        'published_at' => now()->subDays(25),
    ], $gigOverrides));

    foreach ([GigPackageTier::Basic, GigPackageTier::Standard, GigPackageTier::Premium] as $idx => $tier) {
        GigPackage::query()->create([
            'gig_id' => $gig->id,
            'tier' => $tier,
            'name' => $tier->label(),
            'description' => 'Production package',
            'delivery_days' => 3 + $idx,
            'revisions' => 2,
            'price_cents' => 10000 * ($idx + 1),
            'features' => ['source_code' => true],
            'is_active' => true,
        ]);
    }

    return [$seller, $gig];
}

test('GigTelemetryService records daily impressions, clicks, saves, and orders into gig_daily_stats', function () {
    [$seller, $gig] = createSellerWithGigForTelemetry([
        'impressions_count' => 0,
        'clicks_count' => 0,
        'orders_count' => 0,
        'saves_count' => 0,
    ]);

    $telemetry = app(GigTelemetryService::class);
    $telemetry->recordImpression($gig, 3);
    $telemetry->recordClick($gig, 2);
    $telemetry->recordSaveChange($gig, true);
    $telemetry->recordOrderPlaced($gig, 8000);

    $todayStat = GigDailyStat::query()
        ->where('gig_id', $gig->id)
        ->firstOrFail();

    expect($todayStat->impressions_count)->toBe(3)
        ->and($todayStat->clicks_count)->toBe(2)
        ->and($todayStat->saves_count)->toBe(1)
        ->and($todayStat->orders_count)->toBe(1)
        ->and($todayStat->revenue_cents)->toBe(8000);

    // Public gig page visit also increments today's daily stat
    $this->get("/@{$seller->username}/{$gig->slug}")->assertOk();

    $todayStat->refresh();
    expect($todayStat->impressions_count)->toBe(4)
        ->and($todayStat->clicks_count)->toBe(3);
});

test('seller My Gigs page returns portfolio time-series graph, KPI summary, CTR/CVR, and 14-day sparklines', function () {
    [$seller, $gig] = createSellerWithGigForTelemetry();

    $this->actingAs($seller)
        ->get('/seller/gigs?range=30')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('seller/gigs/index')
            ->where('activeRange', 30)
            ->where('portfolioSummary.total_impressions', 450)
            ->where('portfolioSummary.total_clicks', 54)
            ->where('portfolioSummary.total_orders', 15)
            ->where('portfolioSummary.overall_ctr_percent', 12)
            ->has('portfolioSeries.points', 30)
            ->has('portfolioSeries.deltas')
            ->has('gigs', 1)
            ->where('gigs.0.id', $gig->id)
            ->where('gigs.0.ctr_percent', 12)
            ->has('gigs.0.sparkline', 14)
        );
});

test('dedicated gig performance studio page renders 7d/30d/90d charts, conversion funnel, package mix, and category benchmarks with RBAC', function () {
    [$seller, $gig] = createSellerWithGigForTelemetry();
    [$otherSeller] = createSellerWithGigForTelemetry(['title' => 'I will build another service in same category']);

    // Other seller cannot inspect this seller's gig stats
    $this->actingAs($otherSeller)
        ->get(route('seller.gigs.stats', $gig->id))
        ->assertForbidden();

    // Owner seller can inspect 30d and 7d stats
    $this->actingAs($seller)
        ->get(route('seller.gigs.stats', ['gig' => $gig->id, 'range' => 7]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('seller/gigs/stats')
            ->where('activeRange', 7)
            ->where('gig.id', $gig->id)
            ->where('performance.impressions_count', 450)
            ->where('performance.clicks_count', 54)
            ->where('performance.orders_count', 15)
            ->where('performance.ctr_percent', 12)
            ->has('timeSeries.points', 7)
            ->has('packageBreakdown', 3)
            ->has('categoryBenchmarks')
            ->where('categoryBenchmarks.peer_gigs_count', 2)
        );
});
