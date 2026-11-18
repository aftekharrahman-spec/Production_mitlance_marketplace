<?php

use App\Enums\Role;
use App\Models\Category;
use App\Models\Gig;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
});

test('admin can configure Google Search Console meta tag, HTML verification file, Bing token, and SEO indexing settings', function () {
    $admin = User::factory()->staff(Role::SuperAdmin)->create();
    $buyer = User::factory()->buyer()->create();

    // Buyer cannot update seo_settings
    $this->actingAs($buyer)
        ->put(route('admin.settings.update', 'seo_settings'), [
            'default_meta_title' => 'Hacked Title',
            'default_meta_description' => 'Hacked description text here.',
            'robots_index' => true,
            'og_site_name' => 'Mitlance',
        ])
        ->assertForbidden();

    // Admin can paste full <meta name="google-site-verification" content="..." /> tag and it extracts the clean token
    $this->actingAs($admin)
        ->from('/admin/settings')
        ->put(route('admin.settings.update', 'seo_settings'), [
            'default_meta_title' => 'Mitlance — Hire Vetted Global Freelancers',
            'default_meta_description' => 'Fiverr and Upwork style dual-model freelance marketplace with escrow.',
            'default_meta_keywords' => 'freelance, gigs, mitlance, escrow',
            'robots_index' => true,
            'og_site_name' => 'Mitlance',
            'og_default_image' => '/brand/mitlance-logo.jpg',
            'twitter_handle' => '@mitlance',
            'google_site_verification' => '<meta name="google-site-verification" content="GSC_VERIFIED_TOKEN_2026" />',
            'google_html_verification_file' => 'google9876543210fedcba.html',
            'bing_site_verification' => '<meta name="msvalidate.01" content="BING_TOKEN_777" />',
            'yandex_site_verification' => 'YANDEX_TOKEN_888',
            'enable_structured_data' => true,
            'sitemap_include_gigs' => true,
            'sitemap_include_sellers' => true,
            'sitemap_include_jobs' => true,
            'sitemap_include_categories' => true,
        ])
        ->assertRedirect('/admin/settings');

    $seo = PlatformSetting::seoSettings();
    expect($seo['google_site_verification'])->toBe('GSC_VERIFIED_TOKEN_2026')
        ->and($seo['google_html_verification_file'])->toBe('google9876543210fedcba.html')
        ->and($seo['bing_site_verification'])->toBe('BING_TOKEN_777')
        ->and($seo['yandex_site_verification'])->toBe('YANDEX_TOKEN_888')
        ->and($seo['enable_structured_data'])->toBeTrue();
});

test('HTML shell renders Google Search Console verification meta, rich robots directives, and WebSite SearchAction JSON-LD', function () {
    PlatformSetting::setValue('seo_settings', [
        'default_meta_title' => 'Mitlance — Connect. Collaborate. Create.',
        'default_meta_description' => 'Hire vetted global freelancers on Mitlance.',
        'default_meta_keywords' => 'mitlance, freelance gigs, escrow contracts',
        'robots_index' => true,
        'og_site_name' => 'Mitlance',
        'og_default_image' => '/brand/mitlance-logo.jpg',
        'twitter_handle' => '@mitlance',
        'google_site_verification' => 'GSC_LIVE_META_TOKEN_99',
        'google_html_verification_file' => 'google1122334455aabbcc.html',
        'bing_site_verification' => 'BING_LIVE_TOKEN_55',
        'yandex_site_verification' => 'YANDEX_LIVE_TOKEN_66',
        'enable_structured_data' => true,
        'sitemap_include_gigs' => true,
        'sitemap_include_sellers' => true,
        'sitemap_include_jobs' => true,
        'sitemap_include_categories' => true,
    ]);

    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('name="google-site-verification" content="GSC_LIVE_META_TOKEN_99"', false)
        ->assertSee('name="msvalidate.01" content="BING_LIVE_TOKEN_55"', false)
        ->assertSee('name="yandex-verification" content="YANDEX_LIVE_TOKEN_66"', false)
        ->assertSee('max-image-preview:large', false)
        ->assertSee('"@type":"SearchAction"', false)
        ->assertSee('?q={search_term_string}', false);

    // Google HTML file verification endpoint returns 200 for configured file and 404 for unknown file
    $this->get('/google1122334455aabbcc.html')
        ->assertOk()
        ->assertSee('google-site-verification: google1122334455aabbcc.html', false);

    $this->get('/google0000000000unknown.html')
        ->assertNotFound();
});

test('priority XML sitemap includes lastmod, changefreq, and 6-pillar ranking priority while respecting admin toggles', function () {
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();
    $seller = User::factory()->seller()->create(['status' => 'active', 'username' => 'seo_pro_seller']);

    $featuredGig = Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $cat->id,
        'subcategory_id' => $sub->id,
        'title' => 'I will engineer high-ranking SEO SaaS architecture',
        'slug' => 'engineer-high-ranking-seo-saas-architecture',
        'is_featured' => true,
        'ranking_score' => 92.5,
    ]);

    $sitemapRes = $this->get('/sitemap.xml');
    $sitemapRes->assertOk()
        ->assertSee('<loc>'.route('gigs.show', ['username' => 'seo_pro_seller', 'slug' => $featuredGig->slug]).'</loc>', false)
        ->assertSee('<priority>0.9</priority>', false)
        ->assertSee('<changefreq>daily</changefreq>', false);

    // Disabling sitemap_include_gigs omits gig URLs from /sitemap.xml
    $seo = PlatformSetting::seoSettings();
    $seo['sitemap_include_gigs'] = false;
    PlatformSetting::setValue('seo_settings', $seo);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertDontSee($featuredGig->slug, false);
});
