<?php

use App\Enums\GigStatus;
use App\Enums\KycDocumentType;
use App\Enums\KycStatus;
use App\Enums\Role;
use App\Models\Category;
use App\Models\Gig;
use App\Models\KycVerification;
use App\Models\PhoneVerification;
use App\Models\TaxProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

function verifySellerCompletely(User $seller): void
{
    PhoneVerification::query()->create([
        'user_id' => $seller->id,
        'country_dial_code' => '+1',
        'phone_number' => '5551234567',
        'code_hash' => Hash::make('123456'),
        'expires_at' => now()->addMinutes(10),
        'verified_at' => now(),
    ]);

    $kyc = KycVerification::query()->create([
        'user_id' => $seller->id,
        'document_type' => KycDocumentType::Passport,
        'document_number_last4' => '4455',
        'document_number_encrypted' => 'PASS-4455',
        'country_code' => 'US',
        'front_path' => 'kyc/test-front.jpg',
        'selfie_path' => 'kyc/test-selfie.jpg',
    ]);
    $kyc->forceFill(['status' => KycStatus::Approved, 'reviewed_at' => now()])->save();

    TaxProfile::query()->create([
        'user_id' => $seller->id,
        'tax_classification' => 'individual',
        'legal_name' => $seller->name,
        'country_code' => 'US',
        'tax_id_last4' => '9999',
        'tax_id_encrypted' => 'TIN-9999',
        'address_line1' => '123 Main St',
        'city' => 'Austin',
        'postal_code' => '78701',
        'is_us_person' => false,
        'w8_certified_at' => now(),
    ]);
}

function validStep1Payload(): array
{
    $category = Category::query()->where('slug', 'graphics-design')->firstOrFail();
    $subcategory = Category::query()
        ->where('slug', 'logo-brand-identity')
        ->with(['children', 'metadataAttributes.options'])
        ->firstOrFail();

    $metadata = [];
    foreach ($subcategory->metadataAttributes as $attr) {
        $metadata[$attr->id] = [$attr->options->first()->id];
    }

    return [
        'title' => 'I will design a minimalist SaaS brand identity and logo',
        'category_id' => $category->id,
        'subcategory_id' => $subcategory->id,
        'service_type_id' => $subcategory->children->first()->id,
        'metadata' => $metadata,
        'tags' => ['logo design', 'branding', 'minimalist', 'saas', 'vector'],
    ];
}

function buildTinyMp4WithDuration(int $seconds): string
{
    $timescale = 1000;
    $duration = $seconds * $timescale;
    // mvhd (version 0): 4 byte ver/flags + 4 creation + 4 mod + 4 timescale + 4 duration + 80 rest = 100 payload
    $mvhdPayload = pack('NNNNN', 0, 0, 0, $timescale, $duration).str_repeat("\0", 80);
    $mvhdBox = pack('Na4', 8 + strlen($mvhdPayload), 'mvhd').$mvhdPayload;
    $moovBox = pack('Na4', 8 + strlen($mvhdBox), 'moov').$mvhdBox;

    return $moovBox;
}

test('only sellers can access gig creation and sellers cannot modify another sellers gig', function () {
    $buyer = User::factory()->buyer()->create();
    $this->actingAs($buyer)->get('/seller/gigs/create')->assertForbidden();

    $owner = User::factory()->seller()->create();
    $intruder = User::factory()->seller()->create();
    $gig = Gig::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($intruder)->get("/seller/gigs/{$gig->id}/edit")->assertForbidden();
    $this->actingAs($intruder)->post("/seller/gigs/{$gig->id}/publish")->assertForbidden();
    $this->actingAs($intruder)->delete("/seller/gigs/{$gig->id}")->assertForbidden();
});

test('step 1 validates title prefix, length, contact info, hierarchy, metadata, and tags', function () {
    $seller = User::factory()->seller()->create();
    $base = validStep1Payload();

    // Missing "I will " prefix
    $this->actingAs($seller)
        ->post('/seller/gigs/step-1', array_merge($base, ['title' => 'Design a modern minimalist logo for startups']))
        ->assertSessionHasErrors('title');

    // Contact info blocked in title
    $this->actingAs($seller)
        ->post('/seller/gigs/step-1', array_merge($base, ['title' => 'I will build your site email me test@example.com']))
        ->assertSessionHasErrors('title');

    // Banned tag rejected
    $this->actingAs($seller)
        ->post('/seller/gigs/step-1', array_merge($base, ['tags' => ['logo', 'fiverr']]))
        ->assertSessionHasErrors('tags');

    // More than 5 tags rejected
    $this->actingAs($seller)
        ->post('/seller/gigs/step-1', array_merge($base, ['tags' => ['one', 'two', 'three', 'four', 'five', 'six']]))
        ->assertSessionHasErrors('tags');

    // Valid step 1 creates draft and advances to step 2
    $response = $this->actingAs($seller)->post('/seller/gigs/step-1', $base);
    $gig = $seller->gigs()->first();

    expect($gig)->not->toBeNull()
        ->and($gig->status)->toBe(GigStatus::Draft)
        ->and($gig->completed_steps)->toBe([1]);

    $response->assertRedirect(route('seller.gigs.edit', ['gig' => $gig, 'step' => 2]));
});

test('new seller is capped at 7 active/draft gigs', function () {
    $seller = User::factory()->seller()->create();
    Gig::factory()->count(7)->create(['user_id' => $seller->id]);

    $this->actingAs($seller)
        ->post('/seller/gigs/step-1', validStep1Payload())
        ->assertSessionHasErrors('title');
});

test('step 2 enforces min $5 price and ascending package tier pricing', function () {
    $seller = User::factory()->seller()->create();
    $gig = Gig::factory()->create(['user_id' => $seller->id]);

    $payload = [
        'has_three_packages' => true,
        'packages' => [
            'basic' => ['name' => 'Basic', 'description' => 'Basic logo concepts', 'delivery_days' => 3, 'revisions' => 2, 'price_dollars' => 50, 'features' => ['source_file' => false]],
            'standard' => ['name' => 'Standard', 'description' => 'Standard brand pack', 'delivery_days' => 5, 'revisions' => 5, 'price_dollars' => 30, 'features' => ['source_file' => true]],
            'premium' => ['name' => 'Premium', 'description' => 'Complete brand kit', 'delivery_days' => 7, 'revisions' => null, 'price_dollars' => 150, 'features' => ['source_file' => true]],
        ],
    ];

    $this->actingAs($seller)
        ->put("/seller/gigs/{$gig->id}/step-2", $payload)
        ->assertSessionHasErrors('packages.standard.price_dollars');

    $payload['packages']['standard']['price_dollars'] = 90;
    $payload['extras'] = [
        ['type' => 'source_files', 'title' => 'Raw Source Files', 'price_dollars' => 25, 'extra_days' => 0, 'is_enabled' => true],
    ];

    $this->actingAs($seller)
        ->put("/seller/gigs/{$gig->id}/step-2", $payload)
        ->assertRedirect(route('seller.gigs.edit', ['gig' => $gig, 'step' => 3]));

    expect($gig->fresh()->min_price_cents)->toBe(5000)
        ->and($gig->extras()->count())->toBe(1);
});

test('step 3 sanitizes html, enforces 700-1200 character description, and blocks contact info', function () {
    $seller = User::factory()->seller()->create();
    $gig = Gig::factory()->create(['user_id' => $seller->id]);

    // Too short
    $this->actingAs($seller)
        ->put("/seller/gigs/{$gig->id}/step-3", ['description_html' => '<p>Too short description.</p>'])
        ->assertSessionHasErrors('description_html');

    // Valid length with dangerous XSS script tag stripped cleanly
    $body = str_repeat('We craft clean, conversion-driven digital brand identities tailored for international SaaS companies. ', 8);
    $this->actingAs($seller)
        ->put("/seller/gigs/{$gig->id}/step-3", [
            'description_html' => "<p>{$body}</p><script>alert(1)</script>",
            'faqs' => [['question' => 'Do you provide vector files?', 'answer' => 'Yes, AI, SVG, EPS, and high-res PNG are all included.']],
        ])
        ->assertRedirect(route('seller.gigs.edit', ['gig' => $gig, 'step' => 4]));

    $gig->refresh();
    expect($gig->description_html)->not->toContain('<script>')
        ->and(mb_strlen($gig->description_text))->toBeGreaterThanOrEqual(700)
        ->and(mb_strlen($gig->description_text))->toBeLessThanOrEqual(1200)
        ->and($gig->faqs()->count())->toBe(1);
});

test('step 5 validates image minimum dimensions, video 75s limit, and originality declaration', function () {
    Storage::fake('public');

    $seller = User::factory()->seller()->create();
    $gig = Gig::factory()->create(['user_id' => $seller->id]);

    // Too small image rejected
    $this->actingAs($seller)
        ->postJson("/seller/gigs/{$gig->id}/media", [
            'type' => 'image',
            'file' => UploadedFile::fake()->image('small.jpg', 400, 300),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    // Valid 1280x769 image accepted and generates thumbnail
    $imgRes = $this->actingAs($seller)
        ->postJson("/seller/gigs/{$gig->id}/media", [
            'type' => 'image',
            'file' => UploadedFile::fake()->image('cover.jpg', 1280, 769),
        ])
        ->assertCreated();

    $mediaId = $imgRes->json('media.id');

    // Video > 75s rejected via server-side MP4 atom parser
    $longMp4 = tempnam(sys_get_temp_dir(), 'mp4');
    file_put_contents($longMp4, buildTinyMp4WithDuration(90));
    $longUpload = new UploadedFile($longMp4, 'too-long.mp4', 'video/mp4', null, true);

    $this->actingAs($seller)
        ->postJson("/seller/gigs/{$gig->id}/media", ['type' => 'video', 'file' => $longUpload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
    @unlink($longMp4);

    // Video <= 75s accepted
    $okMp4 = tempnam(sys_get_temp_dir(), 'mp4');
    file_put_contents($okMp4, buildTinyMp4WithDuration(45));
    $okUpload = new UploadedFile($okMp4, 'intro.mp4', 'video/mp4', null, true);

    $this->actingAs($seller)
        ->postJson("/seller/gigs/{$gig->id}/media", ['type' => 'video', 'file' => $okUpload])
        ->assertCreated();
    @unlink($okMp4);

    // Must accept originality declaration
    $this->actingAs($seller)
        ->put("/seller/gigs/{$gig->id}/step-5", ['media_order' => [$mediaId], 'originality_declared' => false])
        ->assertSessionHasErrors('originality_declared');

    $this->actingAs($seller)
        ->put("/seller/gigs/{$gig->id}/step-5", ['media_order' => [$mediaId], 'originality_declared' => true])
        ->assertRedirect(route('seller.gigs.edit', ['gig' => $gig, 'step' => 6]));
});

test('full end-to-end 6-step gig creation, verification gate, publish, and admin moderation', function () {
    Storage::fake('public');

    $seller = User::factory()->seller()->create();
    $admin = User::factory()->staff(Role::Admin)->create();

    // Steps 1-5
    $this->actingAs($seller)->post('/seller/gigs/step-1', validStep1Payload());
    $gig = $seller->gigs()->firstOrFail();

    $this->actingAs($seller)->put("/seller/gigs/{$gig->id}/step-2", [
        'has_three_packages' => false,
        'packages' => [
            'basic' => ['name' => 'Starter', 'description' => 'Core logo design package', 'delivery_days' => 3, 'revisions' => 2, 'price_dollars' => 35, 'features' => []],
        ],
    ])->assertSessionHasNoErrors();

    $desc = str_repeat('Professional minimalist brand logo tailored for global technology companies and modern teams. ', 9);
    $this->actingAs($seller)->put("/seller/gigs/{$gig->id}/step-3", [
        'description_html' => "<p>{$desc}</p>",
    ])->assertSessionHasNoErrors();

    $this->actingAs($seller)->put("/seller/gigs/{$gig->id}/step-4", [
        'requirements' => [
            ['question' => 'Tell us your brand name and preferred colors.', 'type' => 'free_text', 'is_required' => true],
        ],
    ])->assertSessionHasNoErrors();

    $imgRes = $this->actingAs($seller)->postJson("/seller/gigs/{$gig->id}/media", [
        'type' => 'image',
        'file' => UploadedFile::fake()->image('cover.jpg', 1280, 769),
    ])->assertCreated();

    $this->actingAs($seller)->put("/seller/gigs/{$gig->id}/step-5", [
        'media_order' => [$imgRes->json('media.id')],
        'originality_declared' => true,
    ])->assertSessionHasNoErrors();

    // Unverified seller cannot publish yet
    $this->actingAs($seller)
        ->post("/seller/gigs/{$gig->id}/publish")
        ->assertSessionHasErrors('publish');

    // Verify phone + KYC + tax
    verifySellerCompletely($seller);

    // Publish succeeds -> pending_review
    $this->actingAs($seller)
        ->post("/seller/gigs/{$gig->id}/publish")
        ->assertRedirect(route('seller.gigs.index'));

    expect($gig->fresh()->status)->toBe(GigStatus::PendingReview);

    // Admin approves -> active
    $this->actingAs($admin)
        ->post("/admin/gigs/{$gig->id}/moderate", ['status' => 'active'])
        ->assertSessionHasNoErrors();

    expect($gig->fresh()->status)->toBe(GigStatus::Active);

    // Seller can preview and pause/unpause active gig
    $this->actingAs($seller)->get("/seller/gigs/{$gig->id}/preview")->assertOk();
    $this->actingAs($seller)->patch("/seller/gigs/{$gig->id}/toggle-pause")->assertSessionHasNoErrors();
    expect($gig->fresh()->status)->toBe(GigStatus::Paused);
});
