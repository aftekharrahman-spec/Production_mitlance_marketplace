<?php

use App\Enums\SellerLevel;
use App\Models\Category;
use App\Models\Gig;
use App\Models\SellerProfile;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
});

test('homepage controller passes topSellers, livePulseItems, featuredGigs, and platformStats to welcome view', function () {
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    $seller = User::factory()->seller()->create([
        'status' => 'active',
        'country_code' => 'GB',
        'last_seen_at' => now(),
    ]);

    $profile = SellerProfile::query()->updateOrCreate(
        ['user_id' => $seller->id],
        [
            'display_name' => 'Elena Architect',
            'tagline' => 'Principal Cloud & AI Systems Architect',
            'bio' => 'Building enterprise SaaS systems.',
            'languages' => [['language' => 'English', 'level' => 'Native']],
            'education' => [],
            'certifications' => [],
            'portfolio_urls' => [],
            'onboarding_step' => 4,
        ],
    );

    $profile->forceFill([
        'onboarding_completed_at' => now(),
        'level' => SellerLevel::TopRated,
        'is_pro_verified' => true,
        'rating_avg' => 4.98,
        'reviews_count' => 84,
        'completed_orders_count' => 110,
    ])->save();

    Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $cat->id,
        'subcategory_id' => $sub->id,
        'title' => 'I will architect your multi-tenant Laravel 12 SaaS platform',
        'min_price_cents' => 15000,
    ]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->has('livePulseItems')
            ->has('topSellers', 1)
            ->where('topSellers.0.name', 'Elena Architect')
            ->where('topSellers.0.is_pro_verified', true)
            ->where('topSellers.0.rating_avg', 4.98)
            ->has('featuredGigs', 1)
            ->where('platformStats.activeGigs', 1)
            ->where('platformStats.activeSellers', 1)
        );
});

test('welcome page implements minimal Fiverr/Upwork editorial marketplace layout without AI gradient clutter', function () {
    $welcome = File::get(resource_path('js/pages/welcome.tsx'));
    $css = File::get(resource_path('css/app.css'));

    expect($welcome)
        ->toContain('Find the right freelance talent, right away.')
        ->toContain('Explore by category')
        ->toContain('Popular services')
        ->toContain('How Mitlance works')
        ->toContain('animate-marquee pause-on-hover')
        ->toContain('workflow-role-pill')
        ->not->toContain('text-gradient')
        ->not->toContain('Live Marketplace Pulse News Ticker');

    expect($css)
        ->toContain('--animate-marquee')
        ->toContain('.pause-on-hover:hover');
});
