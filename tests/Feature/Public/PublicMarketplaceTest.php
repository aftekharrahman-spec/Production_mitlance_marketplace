<?php

use App\Enums\GigPackageTier;
use App\Enums\GigStatus;
use App\Enums\Role;
use App\Enums\SellerLevel;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigMetadataOption;
use App\Models\GigMetadataValue;
use App\Models\GigPackage;
use App\Models\GigTag;
use App\Models\SellerProfile;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Create a seller with an active SellerProfile and an active (or overridden) Gig + Basic package.
 *
 * @param  array<string, mixed>  $sellerOverrides
 * @param  array<string, mixed>  $profileOverrides
 * @param  array<string, mixed>  $gigOverrides
 */
function createMarketplaceGig(
    Category $category,
    Category $subcategory,
    array $sellerOverrides = [],
    array $profileOverrides = [],
    array $gigOverrides = [],
    int $priceCents = 5000,
    int $deliveryDays = 3,
): array {
    $seller = User::factory()->seller()->create(array_merge([
        'status' => 'active',
        'country_code' => 'US',
        'last_seen_at' => now(),
    ], $sellerOverrides));

    $profile = SellerProfile::query()->updateOrCreate(
        ['user_id' => $seller->id],
        [
            'display_name' => $seller->name,
            'tagline' => 'Full-stack marketplace specialist',
            'bio' => 'Delivering production software globally.',
            'languages' => [['language' => 'English', 'level' => 'Native']],
            'education' => [],
            'certifications' => [],
            'portfolio_urls' => [],
            'onboarding_step' => 4,
        ],
    );

    $profile->forceFill(array_merge([
        'onboarding_completed_at' => now(),
    ], $profileOverrides))->save();

    $gigFactory = ($gigOverrides['status'] ?? GigStatus::Active) === GigStatus::Active
        ? Gig::factory()->active()
        : Gig::factory();

    $gig = $gigFactory->create(array_merge([
        'user_id' => $seller->id,
        'category_id' => $category->id,
        'subcategory_id' => $subcategory->id,
        'min_price_cents' => $priceCents,
    ], $gigOverrides));

    GigPackage::query()->create([
        'gig_id' => $gig->id,
        'tier' => GigPackageTier::Basic,
        'name' => 'Basic',
        'description' => 'Core deliverable package',
        'delivery_days' => $deliveryDays,
        'revisions' => 2,
        'price_cents' => $priceCents,
        'features' => ['source_code' => true],
        'is_active' => true,
    ]);

    return [$seller, $gig];
}

test('homepage renders welcome with live categories and only active gigs', function () {
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    [, $activeGig] = createMarketplaceGig($cat, $sub, gigOverrides: ['title' => 'I will engineer a scalable Laravel SaaS API']);
    [, $draftGig] = createMarketplaceGig($cat, $sub, gigOverrides: [
        'title' => 'I will remain a hidden draft gig forever',
        'status' => GigStatus::Draft,
    ]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->has('categories')
            ->has('featuredGigs', 1)
            ->where('featuredGigs.0.id', $activeGig->id)
            ->where('featuredGigs.0.title', 'I will engineer a scalable Laravel SaaS API')
            ->where('platformStats.activeGigs', 1)
        );

    expect($draftGig->status)->toBe(GigStatus::Draft);
});

test('gig catalog filters by search query, price, delivery, seller level, country, online status, metadata options, and sort', function () {
    $categories = Category::query()->where('level', 1)->orderBy('sort_order')->take(2)->get();
    $catA = $categories[0];
    $catB = $categories[1];
    $subA = Category::query()->where('parent_id', $catA->id)->where('level', 2)->with('metadataAttributes.options')->firstOrFail();
    $subB = Category::query()->where('parent_id', $catB->id)->where('level', 2)->firstOrFail();

    [, $budgetGig] = createMarketplaceGig(
        $catA,
        $subA,
        sellerOverrides: ['country_code' => 'DE', 'last_seen_at' => now()],
        profileOverrides: ['level' => SellerLevel::TopRated, 'rating_avg' => 4.9, 'reviews_count' => 80],
        gigOverrides: ['title' => 'I will craft a minimalist SaaS brand logo', 'orders_count' => 45],
        priceCents: 4000,
        deliveryDays: 1,
    );
    GigTag::query()->create(['gig_id' => $budgetGig->id, 'tag' => 'branding', 'slug' => 'branding']);

    [, $expensiveGig] = createMarketplaceGig(
        $catB,
        $subB,
        sellerOverrides: ['country_code' => 'US', 'last_seen_at' => now()->subDays(2)],
        profileOverrides: ['level' => SellerLevel::Level1, 'rating_avg' => 4.2, 'reviews_count' => 10],
        gigOverrides: ['title' => 'I will automate enterprise AI pipelines', 'orders_count' => 5],
        priceCents: 35000,
        deliveryDays: 7,
    );

    // Search by keyword / tag
    $this->get('/gigs?q=branding')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('gigs/index')
            ->has('gigs', 1)
            ->where('gigs.0.id', $budgetGig->id)
        );

    // Filter by category + max_price + delivery + seller level + country + online
    $this->get("/gigs?category={$catA->slug}&max_price=50&delivery=2&level[]=top_rated&country=DE&online=1")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('gigs', 1)
            ->where('gigs.0.id', $budgetGig->id)
        );

    // Non-matching min price excludes $40 gig
    $this->get('/gigs?min_price=100')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('gigs', 1)
            ->where('gigs.0.id', $expensiveGig->id)
        );

    // Metadata attribute option filter
    $attr = $subA->metadataAttributes->first();
    if ($attr && $attr->options->isNotEmpty()) {
        /** @var GigMetadataOption $opt */
        $opt = $attr->options->first();
        GigMetadataValue::query()->create([
            'gig_id' => $budgetGig->id,
            'attribute_id' => $attr->id,
            'option_id' => $opt->id,
        ]);

        $this->get("/gigs?category={$catA->slug}&subcategory={$subA->slug}&options[]={$opt->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('gigs', 1)
                ->where('gigs.0.id', $budgetGig->id)
            );
    }

    // Sort price_desc puts $350 gig first
    $this->get('/gigs?sort=price_desc')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('gigs', 2)
            ->where('gigs.0.id', $expensiveGig->id)
            ->where('gigs.1.id', $budgetGig->id)
        );
});

test('categories index and show validate taxonomy hierarchy', function () {
    $categories = Category::query()->where('level', 1)->orderBy('sort_order')->take(2)->get();
    $cat1 = $categories[0];
    $cat2 = $categories[1];
    $sub1 = Category::query()->where('parent_id', $cat1->id)->where('level', 2)->firstOrFail();
    $sub2 = Category::query()->where('parent_id', $cat2->id)->where('level', 2)->firstOrFail();

    [, $gig] = createMarketplaceGig($cat1, $sub1, gigOverrides: ['title' => 'I will design conversion landing pages']);

    $this->get('/categories')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('categories/index')->has('categories'));

    $this->get("/categories/{$cat1->slug}/{$sub1->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('categories/show')
            ->where('category.slug', $cat1->slug)
            ->where('activeSubcategory.slug', $sub1->slug)
            ->has('gigs', 1)
            ->where('gigs.0.id', $gig->id)
        );

    // Mismatched subcategory under wrong parent category returns 404
    $this->get("/categories/{$cat1->slug}/{$sub2->slug}")->assertNotFound();

    // Inactive category returns 404
    $cat2->update(['is_active' => false]);
    $this->get("/categories/{$cat2->slug}")->assertNotFound();
});

test('public gig detail page tracks one impression per session and blocks non-active gigs from non-owners', function () {
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    [$seller, $activeGig] = createMarketplaceGig($cat, $sub, sellerOverrides: ['username' => 'elena_dev']);
    [, $relatedGig] = createMarketplaceGig($cat, $sub, gigOverrides: ['title' => 'I will optimize PostgreSQL indexes']);
    [, $pausedGig] = createMarketplaceGig($cat, $sub, gigOverrides: [
        'title' => 'I will remain paused for maintenance',
        'status' => GigStatus::Paused,
    ]);

    $url = "/@{$seller->username}/{$activeGig->slug}";

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('gigs/show')
            ->where('isPreview', false)
            ->where('gig.id', $activeGig->id)
            ->has('relatedGigs', 1)
            ->where('relatedGigs.0.id', $relatedGig->id)
        );

    expect($activeGig->fresh()->impressions_count)->toBe(1);

    // Second request in same session should NOT increment impressions again
    $this->get($url)->assertOk();
    expect($activeGig->fresh()->impressions_count)->toBe(1);

    // Non-active gig is 404 for guests and other buyers, but owner can preview
    $pausedOwner = $pausedGig->seller;
    $pausedUrl = "/@{$pausedOwner->username}/{$pausedGig->slug}";

    $this->get($pausedUrl)->assertNotFound();

    $otherBuyer = User::factory()->buyer()->create();
    $this->actingAs($otherBuyer)->get($pausedUrl)->assertNotFound();

    $this->actingAs($pausedOwner)
        ->get($pausedUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isPreview', true));
});

test('public seller profile displays active seller and hides buyers, staff, or suspended sellers', function () {
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    [$seller, $activeGig] = createMarketplaceGig($cat, $sub, sellerOverrides: ['username' => 'marcus_pro']);
    Gig::factory()->create([
        'user_id' => $seller->id,
        'category_id' => $cat->id,
        'subcategory_id' => $sub->id,
        'status' => GigStatus::Draft,
    ]);

    $this->get("/@{$seller->username}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sellers/show')
            ->where('seller.username', 'marcus_pro')
            ->has('gigs', 1)
            ->where('gigs.0.id', $activeGig->id)
        );

    $buyerOnly = User::factory()->buyer()->create(['username' => 'buyer_only']);
    $this->get('/@buyer_only')->assertNotFound();

    $suspendedSeller = User::factory()->seller()->suspended()->create(['username' => 'suspended_user']);
    $this->get('/@suspended_user')->assertNotFound();

    $staff = User::factory()->staff(Role::Admin)->create(['username' => 'staff_admin']);
    $this->get('/@staff_admin')->assertNotFound();
});

test('marketplace members can save and unsave active gigs while guests and staff cannot', function () {
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    [, $activeGig] = createMarketplaceGig($cat, $sub);
    [, $draftGig] = createMarketplaceGig($cat, $sub, gigOverrides: ['status' => GigStatus::Draft]);
    $buyer = User::factory()->buyer()->create();
    $staff = User::factory()->staff(Role::Admin)->create();

    $this->get('/saved')->assertRedirect('/login');
    $this->post("/gigs/{$activeGig->id}/save")->assertRedirect('/login');

    // Cannot save draft gig
    $this->actingAs($buyer)->postJson("/gigs/{$draftGig->id}/save")->assertNotFound();

    // Toggle on -> saved: true
    $this->actingAs($buyer)
        ->postJson("/gigs/{$activeGig->id}/save")
        ->assertOk()
        ->assertJson(['saved' => true]);

    $this->actingAs($buyer)
        ->get('/saved')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('buyer/saved')
            ->has('gigs', 1)
            ->where('gigs.0.id', $activeGig->id)
            ->where('gigs.0.is_saved', true)
        );

    // Toggle off -> saved: false
    $this->actingAs($buyer)
        ->postJson("/gigs/{$activeGig->id}/save")
        ->assertOk()
        ->assertJson(['saved' => false]);

    $this->actingAs($buyer)
        ->get('/saved')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('gigs', 0));

    // Staff cannot access member /saved routes
    $this->actingAs($staff)->get('/saved')->assertRedirect('/admin');
});

test('sitemap xml lists active gigs, sellers, and categories while omitting drafts', function () {
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    [$seller, $activeGig] = createMarketplaceGig($cat, $sub, sellerOverrides: ['username' => 'sitemap_seller']);
    [, $draftGig] = createMarketplaceGig($cat, $sub, gigOverrides: ['status' => GigStatus::Draft]);

    $response = $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=utf-8');

    $body = (string) $response->getContent();
    expect($body)
        ->toContain("/@{$seller->username}/{$activeGig->slug}")
        ->toContain("/@{$seller->username}")
        ->toContain("/categories/{$cat->slug}")
        ->not->toContain($draftGig->slug);
});
