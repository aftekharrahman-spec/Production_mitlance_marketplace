<?php

use App\Models\Category;
use App\Models\CmsPost;
use App\Models\Gig;
use App\Models\KbArticle;
use App\Models\PlatformSetting;
use App\Models\ProjectJob;
use App\Models\User;
use App\Rules\Username;
use Database\Seeders\CmsSeeder;
use Database\Seeders\DemoGigsSeeder;
use Database\Seeders\DemoJobsSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\KbSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([
        ReferenceDataSeeder::class,
        DemoUsersSeeder::class,
        DemoGigsSeeder::class,
        DemoJobsSeeder::class,
        KbSeeder::class,
        CmsSeeder::class,
    ]);
});

it('resolves every Inertia::render component referenced in controllers and routes on disk', function () {
    $files = array_merge(
        File::allFiles(app_path('Http/Controllers')),
        File::allFiles(base_path('routes')),
    );

    $checked = 0;

    foreach ($files as $file) {
        $content = File::get($file->getPathname());
        if (preg_match_all("/Inertia::render\(\s*['\"]([^'\"]+)['\"]/", $content, $matches)) {
            foreach ($matches[1] as $page) {
                $tsxPath = resource_path("js/pages/{$page}.tsx");
                expect(File::exists($tsxPath))
                    ->toBeTrue("Missing Inertia page component: {$tsxPath} (referenced in {$file->getRelativePathname()})");
                $checked++;
            }
        }
    }

    expect($checked)->toBeGreaterThan(50);
});

it('renders all guest and public routes cleanly without errors', function () {
    $gig = Gig::query()->with('seller')->firstOrFail();
    $job = ProjectJob::query()->firstOrFail();
    $kb = KbArticle::query()->firstOrFail();
    $post = CmsPost::query()->firstOrFail();
    $category = Category::query()->whereNull('parent_id')->firstOrFail();

    $publicUrls = [
        '/',
        '/gigs',
        "/@{$gig->seller->username}",
        "/@{$gig->seller->username}/{$gig->slug}",
        '/categories',
        "/categories/{$category->slug}",
        '/jobs',
        "/jobs/{$job->slug}",
        '/help',
        "/help/articles/{$kb->slug}",
        '/blog',
        "/blog/{$post->slug}",
        '/pages/terms',
        '/pages/privacy',
        '/pages/trust-and-safety',
        '/login',
        '/register',
        '/sitemap.xml',
        '/health',
    ];

    foreach ($publicUrls as $url) {
        $status = $this->get($url)->status();
        expect($status)->toBe(200, "Expected 200 for guest URL [{$url}], got {$status}");
    }

    expect(File::exists(public_path('robots.txt')))->toBeTrue();
    expect(File::get(public_path('robots.txt')))->toContain('Sitemap: /sitemap.xml');
});

it('renders all buyer, seller, support, and admin panel GET routes with proper authorization', function () {
    $buyer = User::query()->where('email', 'buyer@hirely.test')->firstOrFail();
    $seller = User::query()->where('email', 'seller@hirely.test')->firstOrFail();
    $support = User::query()->where('email', 'support@hirely.test')->firstOrFail();
    $superAdmin = User::query()->where('email', 'superadmin@hirely.test')->firstOrFail();

    $buyerRoutes = [
        '/dashboard',
        '/saved',
        '/orders',
        '/jobs/mine',
        '/jobs/create',
        '/contracts',
        '/disputes',
        '/billing',
        '/inbox',
        '/tickets',
        '/settings/profile',
        '/settings/password',
        '/settings/notifications',
        '/settings/privacy',
        '/settings/appearance',
    ];

    foreach ($buyerRoutes as $url) {
        $status = $this->actingAs($buyer)->get($url)->status();
        expect($status)->toBe(200, "Expected 200 for buyer URL [{$url}], got {$status}");
    }

    $sellerRoutes = [
        '/dashboard',
        '/become-a-seller',
        '/seller/onboarding',
        '/seller/gigs',
        '/seller/gigs/create',
        '/seller/orders',
        '/seller/proposals',
        '/seller/connects',
        '/seller/earnings',
        '/seller/analytics',
        '/seller/reviews',
    ];

    foreach ($sellerRoutes as $url) {
        $status = $this->actingAs($seller)->get($url)->status();
        expect($status)->toBe(200, "Expected 200 for seller URL [{$url}], got {$status}");
    }

    $supportRoutes = [
        '/support',
        '/support/tickets',
        '/support/chat',
        '/support/disputes',
        '/support/kb',
        '/support/users',
        "/support/users/{$buyer->id}",
    ];

    foreach ($supportRoutes as $url) {
        $status = $this->actingAs($support)->get($url)->status();
        expect($status)->toBe(200, "Expected 200 for support URL [{$url}], got {$status}");
    }

    $adminRoutes = [
        '/admin',
        '/admin/users',
        "/admin/users/{$buyer->id}",
        '/admin/kyc',
        '/admin/gigs',
        '/admin/messages/flagged',
        '/admin/jobs',
        '/admin/categories',
        '/admin/transactions',
        '/admin/withdrawals',
        '/admin/content',
        '/admin/staff',
        '/admin/audit',
        '/admin/settings',
        '/admin/communications',
    ];

    foreach ($adminRoutes as $url) {
        $status = $this->actingAs($superAdmin)->get($url)->status();
        expect($status)->toBe(200, "Expected 200 for admin URL [{$url}], got {$status}");
    }
});

it('switches document direction cleanly between rtl (ar) and ltr (en) across panels', function () {
    $seller = User::query()->where('email', 'seller@hirely.test')->firstOrFail();

    $this->actingAs($seller)
        ->post(route('locale.update'), ['locale' => 'ar'])
        ->assertRedirect();

    $this->actingAs($seller)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale.current', 'ar')
            ->where('locale.dir', 'rtl')
        );

    $this->actingAs($seller)
        ->post(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect();

    $this->actingAs($seller)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('dir="ltr"', false);
});

it('serves official Mitlance brand identity, vector logo assets, and reserved username protection', function () {
    expect(PlatformSetting::siteSettings()['site_name'])->toBe('Mitlance Marketplace')
        ->and(PlatformSetting::seoSettings()['og_site_name'])->toBe('Mitlance')
        ->and(in_array('mitlance', Username::RESERVED, true))->toBeTrue()
        ->and(File::exists(public_path('logo.svg')))->toBeTrue()
        ->and(File::exists(public_path('brand/mitlance-logo.jpg')))->toBeTrue();

    $this->get('/')
        ->assertOk()
        ->assertSee('Mitlance', false)
        ->assertSee('/logo.svg', false);
});
