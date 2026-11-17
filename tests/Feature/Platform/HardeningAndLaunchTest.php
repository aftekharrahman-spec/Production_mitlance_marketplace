<?php

use App\Enums\GigPackageTier;
use App\Enums\JobContractType;
use App\Enums\JobDuration;
use App\Enums\JobExperienceLevel;
use App\Enums\JobStatus;
use App\Enums\JobVisibility;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigPackage;
use App\Models\Order;
use App\Models\ProjectJob;
use App\Models\SellerProfile;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Seeders\CmsSeeder;
use Database\Seeders\KbSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

it('switches locales including RTL arabic, persists user locale, and emits defensive security headers', function () {
    $buyer = User::factory()->buyer()->create(['locale' => 'en']);

    // Defensive OWASP security headers present on web responses
    $homeResp = $this->get(route('home'));
    $homeResp->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

    // Switch locale to Arabic (RTL)
    $this->actingAs($buyer)
        ->post(route('locale.update'), ['locale' => 'ar'])
        ->assertRedirect();

    expect($buyer->fresh()?->locale)->toBe('ar');

    $dashboardResp = $this->actingAs($buyer->fresh())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale.current', 'ar')
            ->where('locale.dir', 'rtl')
        );

    expect($dashboardResp->getContent())->toContain('dir="rtl"');

    // Invalid locale rejected
    $this->actingAs($buyer)->post(route('locale.update'), ['locale' => 'invalid'])->assertSessionHasErrors('locale');
});

it('serves health endpoint, readiness CLI check, and expanded SEO sitemap', function () {
    $this->seed([KbSeeder::class, CmsSeeder::class]);

    $cat = Category::query()->where('level', 1)->firstOrFail();
    $buyer = User::factory()->buyer()->create(['username' => 'seo_buyer_1']);
    $seller = User::factory()->seller()->create(['username' => 'seo_seller_1']);

    Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $cat->id,
        'title' => 'I will deploy hardened Laravel clusters',
        'slug' => 'deploy-hardened-laravel-clusters',
    ]);

    ProjectJob::query()->create([
        'buyer_id' => $buyer->id,
        'category_id' => $cat->id,
        'title' => 'Global Marketplace SRE Audit',
        'slug' => 'global-marketplace-sre-audit-'.Str::random(4),
        'description' => 'Audit production readiness.',
        'contract_type' => JobContractType::Fixed,
        'budget_max_cents' => 40000,
        'estimated_duration' => JobDuration::OneToFourWeeks,
        'experience_level' => JobExperienceLevel::Expert,
        'visibility' => JobVisibility::Public,
        'status' => JobStatus::Open,
        'published_at' => now(),
    ]);

    $this->getJson(route('health'))
        ->assertOk()
        ->assertJson([
            'status' => 'ok',
            'checks' => [
                'database' => 'up',
                'storage' => 'writable',
            ],
        ]);

    $this->artisan('app:health-check')->assertExitCode(0);

    $sitemap = $this->get(route('sitemap'))->assertOk();
    $xml = $sitemap->getContent();
    expect($xml)->toContain('/pages/terms')
        ->toContain('/blog/double-entry-escrow-and-instant-invoices')
        ->toContain('/help/articles/how-hirely-escrow-protects-funds')
        ->toContain('deploy-hardened-laravel-clusters')
        ->toContain('global-marketplace-sre-audit');
});

it('exports sanitized GDPR personal data JSON excluding internal staff notes and supports privacy controls', function () {
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $buyer = User::factory()->buyer()->create(['name' => 'GDPR Buyer']);
    $seller = User::factory()->seller()->create(['name' => 'GDPR Seller']);
    SellerProfile::query()->create([
        'user_id' => $seller->id,
        'display_name' => $seller->name,
        'onboarding_step' => 4,
    ]);
    $gig = Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $cat->id,
        'title' => 'I will build GDPR audit exporters',
    ]);
    GigPackage::query()->create([
        'gig_id' => $gig->id,
        'tier' => GigPackageTier::Basic,
        'name' => 'Basic',
        'description' => 'Core',
        'delivery_days' => 3,
        'price_cents' => 5000,
        'features' => [],
        'is_active' => true,
    ]);

    Order::query()->create([
        'order_number' => Order::generateOrderNumber(),
        'gig_id' => $gig->id,
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'gig_title' => $gig->title,
        'package_tier' => GigPackageTier::Basic,
        'package_name' => 'Basic',
        'package_description' => 'Core',
        'delivery_days' => 3,
        'unit_price_cents' => 5000,
        'extras_cents' => 0,
        'subtotal_cents' => 5000,
        'buyer_fee_cents' => 450,
        'seller_commission_cents' => 1000,
        'seller_net_cents' => 4000,
        'total_cents' => 5450,
        'currency' => 'USD',
        'status' => OrderStatus::InProgress,
    ]);

    $support = User::factory()->staff(Role::Support)->create();
    $ticket = SupportTicket::query()->create([
        'ticket_number' => 'TKT-GDPR-01',
        'user_id' => $buyer->id,
        'subject' => 'Data export inquiry',
        'category' => TicketCategory::General,
        'priority' => TicketPriority::Normal,
        'status' => TicketStatus::Open,
    ]);
    $ticket->replies()->create([
        'user_id' => $buyer->id,
        'author_role' => 'customer',
        'is_internal_note' => false,
        'body' => 'Public customer ticket inquiry.',
    ]);
    $ticket->replies()->create([
        'user_id' => $support->id,
        'author_role' => 'agent',
        'is_internal_note' => true,
        'body' => 'TOP_SECRET_INTERNAL_STAFF_NOTE',
    ]);

    $this->actingAs($buyer)->get(route('privacy.show'))->assertOk();

    $exportResp = $this->actingAs($buyer)->get(route('privacy.export'))->assertOk();
    $raw = $exportResp->getContent();
    expect($raw)->toContain('GDPR Buyer')
        ->toContain('Public customer ticket inquiry.')
        ->not->toContain('TOP_SECRET_INTERNAL_STAFF_NOTE')
        ->not->toContain($buyer->password);

    $this->actingAs($buyer)
        ->post(route('privacy.sessions.logout'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();
});
