<?php

use App\Contracts\GigSearchEngineInterface;
use App\Enums\GigStatus;
use App\Enums\OrderStatus;
use App\Jobs\RecordGigTelemetryJob;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigDailyStat;
use App\Models\GigMedia;
use App\Models\Order;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\Cache\MarketplaceCacheService;
use App\Services\GigSearchService;
use App\Services\Mail\DynamicMailConfigurator;
use App\Services\Ranking\GigTelemetryService;
use App\Services\Reputation\SellerLevelEngine;
use App\Support\StorageDisks;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\StarterGigsSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('versioned marketplace cache hits reuse values and automatically invalidate on model mutations', function () {
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class]);

    /** @var MarketplaceCacheService $cache */
    $cache = app(MarketplaceCacheService::class);
    $cache->bumpAll();

    $homeComputations = 0;
    $first = $cache->rememberHome('test-landing', function () use (&$homeComputations): array {
        $homeComputations++;

        return ['count' => $homeComputations];
    });
    $second = $cache->rememberHome('test-landing', function () use (&$homeComputations): array {
        $homeComputations++;

        return ['count' => $homeComputations];
    });

    expect($first['count'])->toBe(1)
        ->and($second['count'])->toBe(1)
        ->and($homeComputations)->toBe(1);

    // Mutating a Category advances all namespaces (including taxonomy & home)
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $cat->forceFill(['description' => 'Updated enterprise taxonomy'])->save();

    $third = $cache->rememberHome('test-landing', function () use (&$homeComputations): array {
        $homeComputations++;

        return ['count' => $homeComputations];
    });

    expect($third['count'])->toBe(2)
        ->and($homeComputations)->toBe(2);
});

test('authenticated nav notification badges cache and invalidate immediately when read or created', function () {
    $this->seed([RolesAndPermissionsSeeder::class]);
    $buyer = User::factory()->create();

    $this->actingAs($buyer)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('unreadCounts.notifications', 0)
            ->has('recentNotifications', 0));

    $buyer->notifyNow(new MarketplaceAlert(
        category: 'orders',
        title: 'Escrow Funded',
        body: 'Order #1001 is active.',
        actionUrl: '/dashboard',
    ));

    $this->actingAs($buyer)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('unreadCounts.notifications', 1)
            ->has('recentNotifications', 1));

    $this->actingAs($buyer)
        ->postJson(route('notifications.read-all'))
        ->assertOk()
        ->assertJson(['unread_notifications' => 0]);

    $this->actingAs($buyer)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('unreadCounts.notifications', 0));
});

test('gig search engine contract is bound, executes clean recommended ranking join, and clamps extreme filters', function () {
    Storage::fake('public');
    $this->seed(StarterGigsSeeder::class);

    $engine = app(GigSearchEngineInterface::class);
    expect($engine)->toBeInstanceOf(GigSearchService::class);

    $results = $engine->search([
        'q' => 'Laravel',
        'sort' => 'recommended',
    ], 500);

    expect($results->perPage())->toBe((int) config('mitlance.search.max_per_page', 48))
        ->and($results->total())->toBeGreaterThanOrEqual(1);

    DB::enableQueryLog();
    $engine->search([
        'options' => range(1, 35),
        'sort' => 'recommended',
    ], 12);
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $mainSql = collect($queries)->pluck('query')->first(fn (string $sql): bool => str_contains($sql, 'gig_metadata_values'));
    expect($mainSql)->not->toBeNull()
        ->and(preg_match_all('/from\s+[`"]?gig_metadata_values[`"]?/i', (string) $mainSql))
        ->toBe((int) config('mitlance.search.max_option_filters', 10));
});

test('storage disks helper supports env cloud/cdn switching while preserving legacy public gig media records', function () {
    Storage::fake('public');
    $this->seed(StarterGigsSeeder::class);

    $media = GigMedia::query()->firstOrFail();
    expect($media->disk)->toBe('public')
        ->and($media->url)->toContain('/storage/');

    config()->set('mitlance.media_disk', 'cdn');
    config()->set('filesystems.disks.cdn.url', 'https://cdn.mitlance.com/storage');
    app('filesystem')->forgetDisk('cdn');

    expect(StorageDisks::publicMedia())->toBe('cdn')
        ->and(StorageDisks::publicUrl('avatars/seller-42.webp'))->toBe('https://cdn.mitlance.com/storage/avatars/seller-42.webp')
        ->and($media->fresh()?->url)->toContain('/storage/');
});

test('telemetry supports race-free upserts and async queued job offloading', function () {
    Storage::fake('public');
    $this->seed(StarterGigsSeeder::class);
    $gig = Gig::query()->where('status', GigStatus::Active->value)->firstOrFail();

    Queue::fake();
    config()->set('queue.default', 'database');
    config()->set('mitlance.telemetry.async', true);

    /** @var GigTelemetryService $telemetry */
    $telemetry = app(GigTelemetryService::class);
    $telemetry->recordViewTelemetry($gig, true, true);

    Queue::assertPushed(RecordGigTelemetryJob::class, function (RecordGigTelemetryJob $job) use ($gig): bool {
        return $job->gigId === $gig->id && $job->recordImpression && $job->recordClick;
    });

    $beforeImpr = $gig->impressions_count;
    $beforeClicks = $gig->clicks_count;

    (new RecordGigTelemetryJob($gig->id, true, true, now()->toDateString()))->handle($telemetry);
    (new RecordGigTelemetryJob($gig->id, true, false, now()->toDateString()))->handle($telemetry);

    $gig->refresh();
    expect($gig->impressions_count)->toBe($beforeImpr + 2)
        ->and($gig->clicks_count)->toBe($beforeClicks + 1)
        ->and(GigDailyStat::query()->where('gig_id', $gig->id)->where('stat_date', now()->toDateString())->count())->toBe(1);
});

test('seller level engine computes sql aggregates accurately without model hydration', function () {
    Storage::fake('public');
    $this->seed(StarterGigsSeeder::class);

    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();
    $gig = $seller->gigs()->firstOrFail();

    Order::query()->create([
        'order_number' => 'ORD-SCALE-001',
        'gig_id' => $gig->id,
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'package_tier' => 'basic',
        'gig_title' => $gig->title,
        'package_name' => 'Basic',
        'package_description' => 'Starter delivery package',
        'unit_price_cents' => 10000,
        'extras_cents' => 0,
        'subtotal_cents' => 10000,
        'buyer_fee_cents' => 500,
        'seller_commission_cents' => 2000,
        'seller_net_cents' => 8000,
        'total_cents' => 10500,
        'currency' => 'USD',
        'delivery_days' => 3,
        'extra_days' => 0,
        'status' => OrderStatus::Completed->value,
        'is_late' => false,
        'paid_at' => now()->subDays(5),
        'delivered_at' => now()->subDays(2),
        'due_at' => now()->subDay(),
        'completed_at' => now()->subDay(),
    ]);

    Order::query()->create([
        'order_number' => 'ORD-SCALE-002',
        'gig_id' => $gig->id,
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'package_tier' => 'basic',
        'gig_title' => $gig->title,
        'package_name' => 'Basic',
        'package_description' => 'Late delivery package',
        'unit_price_cents' => 10000,
        'extras_cents' => 0,
        'subtotal_cents' => 10000,
        'buyer_fee_cents' => 500,
        'seller_commission_cents' => 2000,
        'seller_net_cents' => 8000,
        'total_cents' => 10500,
        'currency' => 'USD',
        'delivery_days' => 3,
        'extra_days' => 0,
        'status' => OrderStatus::Completed->value,
        'is_late' => true,
        'paid_at' => now()->subDays(6),
        'delivered_at' => now()->subDay(),
        'due_at' => now()->subDays(2),
        'completed_at' => now()->subDay(),
    ]);

    /** @var SellerLevelEngine $engine */
    $engine = app(SellerLevelEngine::class);
    $metrics = $engine->computeMetrics($seller->id);

    expect($metrics['completed_orders_count'])->toBe(2)
        ->and($metrics['completion_rate'])->toBe(100.0)
        ->and($metrics['on_time_rate'])->toBe(50.0);
});

test('scheduled commands are deduplicated and guarded against overlap across scaling nodes', function () {
    $schedule = app(Schedule::class);
    $events = collect($schedule->events());

    $rankingEvents = $events->filter(fn ($event) => str_contains((string) $event->command, 'gigs:recompute-ranking'));
    expect($rankingEvents)->toHaveCount(1)
        ->and($rankingEvents->first()?->withoutOverlapping)->toBeTrue();

    foreach (['orders:auto-complete', 'wallet:settle-clearance', 'sellers:recompute-levels', 'support:check-sla'] as $cmd) {
        $match = $events->first(fn ($event) => str_contains((string) $event->command, $cmd));
        expect($match)->not->toBeNull()
            ->and($match?->withoutOverlapping)->toBeTrue();
    }
});

test('health endpoint, cached sitemap headers, composite indexes, and dynamic mail configurator behave reliably', function () {
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class]);

    $health = $this->get('/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database', 'up')
        ->assertJsonPath('checks.cache', 'up')
        ->assertJsonPath('checks.storage', 'writable');
    expect($health->headers->get('Cache-Control'))->toContain('no-store');

    $sitemap = $this->get('/sitemap.xml')->assertOk();
    expect($sitemap->headers->get('Cache-Control'))->toContain('max-age=900');

    expect(Schema::hasIndex('gigs', 'gigs_status_cat_rank_idx'))->toBeTrue()
        ->and(Schema::hasIndex('notifications', 'notifications_notifiable_read_created_idx'))->toBeTrue()
        ->and(Schema::hasIndex('ledger_entries', 'ledger_clearance_settlement_idx'))->toBeTrue()
        ->and(Schema::hasIndex('project_jobs', 'project_jobs_visibility_status_pub_idx'))->toBeTrue()
        ->and(Schema::hasIndex('gig_tags', 'gig_tags_tag_idx'))->toBeTrue();

    app(DynamicMailConfigurator::class)->apply();
    app(DynamicMailConfigurator::class)->apply();
    expect(true)->toBeTrue();
});
