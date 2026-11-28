<?php

use App\Enums\GigMediaType;
use App\Enums\GigStatus;
use App\Models\AiGigGeneration;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Gig;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\StarterAccountsSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function makeRealTestPngDataUri(int $w = 640, int $h = 360, int $r = 18, int $g = 94, int $b = 178): string
{
    $im = imagecreatetruecolor($w, $h);
    $bg = imagecolorallocate($im, $r, $g, $b);
    imagefilledrectangle($im, 0, 0, $w, $h, $bg);
    $acc = imagecolorallocate($im, 250, 204, 21);
    imagefilledellipse($im, (int) ($w / 2), (int) ($h / 2), 180, 180, $acc);
    ob_start();
    imagepng($im, null, 6);
    $raw = ob_get_clean();
    imagedestroy($im);

    return 'data:image/png;base64,'.base64_encode((string) $raw);
}

function configurePhase27OpenRouter(array $overrides = []): void
{
    PlatformSetting::setValue('ai_agent_settings', array_merge([
        'enabled' => true,
        'api_key_encrypted' => Crypt::encryptString('sk-or-v1-phase27-live-test-key-abcdef1234'),
        'base_url' => 'https://openrouter.ai/api/v1',
        'primary_model' => 'openai/gpt-4o-mini',
        'fallback_model' => 'google/gemini-2.0-flash-001',
        'image_model' => 'black-forest-labs/flux.2-klein-4b',
        'fallback_image_model' => 'google/gemini-2.5-flash-image',
        'allow_builtin_fallback' => true,
        'daily_limit_per_seller' => 15,
        'daily_image_limit_per_seller' => 20,
        'max_tokens' => 2600,
        'autonomous_sampling' => true,
        'system_guardrails' => 'Clean international marketplace visuals.',
        'last_verified_at' => null,
        'last_verified_label' => null,
        'last_image_verified_at' => null,
        'last_image_verified_model' => null,
    ], $overrides));
}

test('openrouter dual-modality image engine uses autonomous sampling, retries modality mismatch, and fails over cleanly to fallback image model', function () {
    Storage::fake('public');
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);
    configurePhase27OpenRouter();

    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    $pngDataUri = makeRealTestPngDataUri(800, 450, 15, 118, 110);

    $blueprintJson = json_encode([
        'title' => 'I will build a production SaaS analytics dashboard in Laravel and React',
        'category_id' => $cat->id,
        'subcategory_id' => $sub->id,
        'tags' => ['laravel', 'react', 'saas', 'dashboard', 'typescript'],
        'packages' => [
            'basic' => ['name' => 'Starter MVP', 'description' => 'Core SaaS dashboard layout with auth', 'delivery_days' => 3, 'revisions' => 2, 'price_dollars' => 95],
            'standard' => ['name' => 'Growth Suite', 'description' => 'Full analytics SaaS with Stripe billing', 'delivery_days' => 6, 'revisions' => 4, 'price_dollars' => 220],
            'premium' => ['name' => 'Enterprise Platform', 'description' => 'Multi-tenant architecture & launch QA', 'delivery_days' => 10, 'revisions' => null, 'price_dollars' => 480],
        ],
        'extras' => [
            ['type' => 'extra_fast_delivery', 'title' => 'Express 48h Sprint', 'description' => 'Priority delivery', 'price_dollars' => 65, 'extra_days' => -1],
            ['type' => 'source_files', 'title' => 'Full CI/CD Docs', 'description' => 'Deployment playbooks', 'price_dollars' => 55, 'extra_days' => 1],
        ],
        'description_html' => '<h3>Production SaaS Engineering</h3><p>Launch a scalable web platform engineered for reliability, crisp UX, and high buyer conversion across international markets.</p><ul><li>Clean Laravel &amp; React architecture</li><li>Automated testing and security checks</li><li>Clear milestone delivery inside Mitlance</li></ul>',
        'faqs' => [
            ['question' => 'Do you provide full source ownership?', 'answer' => 'Yes, complete repository and intellectual property transfer upon acceptance.'],
            ['question' => 'Can you integrate Stripe payments?', 'answer' => 'Yes, subscriptions, checkout sessions, and webhooks are fully supported.'],
            ['question' => 'How many revisions are included?', 'answer' => 'Starter includes 2 rounds, Growth includes 4 rounds, Enterprise includes unlimited refinements.'],
            ['question' => 'Do you help with deployment?', 'answer' => 'Yes, we provide clean production deployment guidance and environment checklists.'],
        ],
        'requirements' => [
            ['question' => 'Describe your SaaS product goals and primary user roles.', 'type' => 'free_text', 'options' => [], 'allow_multiple' => false, 'is_required' => true],
            ['question' => 'Share wireframes or brand guidelines if available.', 'type' => 'file', 'options' => [], 'allow_multiple' => false, 'is_required' => false],
        ],
        'cover_prompt' => 'Ultra-clean 16:9 dark emerald SaaS analytics dashboard hero mockup with volumetric studio rim light, zero text watermark.',
        'art_direction' => [
            'image_prompt' => 'Ultra-clean 16:9 dark emerald SaaS analytics dashboard hero mockup with volumetric studio rim light, photorealistic glass layers, zero text watermark.',
            'visual_concept' => 'Executive dark-glass SaaS dashboard spotlight with emerald data luminescence',
            'focal_subject' => 'Frameless floating SaaS analytics interface',
            'lighting_mood' => 'Crisp studio rim lighting with subtle teal glow',
            'color_palette' => 'Obsidian slate, emerald luminescence, crisp silver accents',
            'composition_style' => '16:9 rule-of-thirds commercial showcase',
        ],
    ], JSON_THROW_ON_ERROR);

    Http::fake([
        'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
            // 1. Blueprint text generation (autonomous sampling — NO fixed temperature!)
            ->push([
                'model' => 'openai/gpt-4o-mini',
                'choices' => [['message' => ['content' => $blueprintJson]]],
                'usage' => ['prompt_tokens' => 350, 'completion_tokens' => 680, 'cost' => 0.0005],
            ], 200)
            // 2. Primary FLUX with modalities=['image'] returns 400 modality error -> triggers alternate modality retry
            ->push(['error' => ['message' => 'Temporary schema mismatch on image modality']], 400)
            // 3. Primary FLUX retry with modalities=['image','text'] returns 503 -> triggers automatic failover!
            ->push(['error' => ['message' => 'FLUX upstream busy']], 503)
            // 4. Fallback Gemini Flash Image succeeds with real PNG data URI + exact cost
            ->push([
                'model' => 'google/gemini-2.5-flash-image',
                'choices' => [['message' => ['images' => [['image_url' => ['url' => $pngDataUri]]]]]],
                'usage' => ['cost' => 0.039],
            ], 200),
    ]);

    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.generate'), [
            'category_id' => $cat->id,
            'subcategory_id' => $sub->id,
            'service_summary' => 'build a production SaaS analytics dashboard in Laravel and React',
            'voice_transcript' => 'আমি একটি ডার্ক প্রিমিয়াম SaaS ড্যাশবোর্ড থাম্বনেইল চাই',
            'voice_locale' => 'bn-BD',
        ])
        ->assertCreated()
        ->assertJsonPath('generation.image_provider', 'openrouter_ai')
        ->assertJsonPath('generation.image_model_used', 'google/gemini-2.5-flash-image');

    // Verify exact OpenRouter HTTP requests: no fixed temperature on text + pure diffusion ['image'] first on FLUX!
    $recorded = Http::recorded();
    expect($recorded)->toHaveCount(4);

    /** @var HttpClientRequest $textReq */
    $textReq = $recorded[0][0];
    expect($textReq->data())->not->toHaveKey('temperature')
        ->and($textReq['model'])->toBe('openai/gpt-4o-mini');

    /** @var HttpClientRequest $fluxFirst */
    $fluxFirst = $recorded[1][0];
    expect($fluxFirst['model'])->toBe('black-forest-labs/flux.2-klein-4b')
        ->and($fluxFirst['modalities'])->toBe(['image']);

    /** @var HttpClientRequest $fluxRetry */
    $fluxRetry = $recorded[2][0];
    expect($fluxRetry['model'])->toBe('black-forest-labs/flux.2-klein-4b')
        ->and($fluxRetry['modalities'])->toBe(['image', 'text']);

    /** @var HttpClientRequest $fallbackReq */
    $fallbackReq = $recorded[3][0];
    expect($fallbackReq['model'])->toBe('google/gemini-2.5-flash-image')
        ->and($fallbackReq['modalities'])->toBe(['image', 'text']);

    $gen = AiGigGeneration::query()->latest('id')->firstOrFail();
    expect($gen->image_provider)->toBe('openrouter_ai')
        ->and($gen->image_model_used)->toBe('google/gemini-2.5-flash-image')
        ->and($gen->cover_image_width)->toBe(1280)
        ->and($gen->cover_image_height)->toBe(769)
        ->and($gen->voice_locale)->toBe('bn-BD')
        ->and($gen->art_direction['focal_subject'])->toBe('Frameless floating SaaS analytics interface')
        ->and($gen->cover_history)->toHaveCount(1)
        ->and($gen->estimated_cost_micros)->toBeGreaterThanOrEqual(39_000)
        ->and(Storage::disk('public')->exists((string) $gen->cover_image_path))->toBeTrue();
});

test('2-stage bengali voice-to-ai-thumbnail pipeline scrubs leaks, generates real flux png, updates history switcher, and attaches chosen thumbnail to draft gig', function () {
    Storage::fake('public');
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);

    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    // Start with an offline draft (cover #1)
    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.generate'), [
            'category_id' => $cat->id,
            'subcategory_id' => $sub->id,
            'service_summary' => 'design a modern brand logo identity kit for startups',
        ])
        ->assertCreated();

    $gen = AiGigGeneration::query()->where('user_id', $seller->id)->latest('id')->firstOrFail();
    $initialCoverPath = (string) $gen->cover_image_path;
    expect($gen->image_provider)->toBe('studio_fallback');

    // Now Super Admin enables OpenRouter FLUX lowest-cost model
    configurePhase27OpenRouter();
    $fluxPngUri = makeRealTestPngDataUri(1024, 576, 88, 28, 135);

    Http::fake([
        'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
            // Stage 1: ThumbnailArtDirectorService processes Bengali voice brief
            ->push([
                'model' => 'openai/gpt-4o-mini',
                'choices' => [['message' => ['content' => json_encode([
                    'image_prompt' => 'Luxury 16:9 minimalist sculpted metallic monogram logo presentation on matte charcoal stone pedestal, soft architectural studio lighting, golden rim highlights, photorealistic commercial design agency showcase, zero watermarks.',
                    'visual_concept' => 'Luxury tactile monogram presentation with sculpted matte stone and warm gold rim lighting',
                    'focal_subject' => 'Embossed metallic brand monogram on charcoal pedestal',
                    'lighting_mood' => 'Soft studio softbox with warm champagne gold rim light',
                    'color_palette' => 'Matte charcoal, champagne gold, warm ivory',
                    'composition_style' => '16:9 centered architectural studio showcase',
                    'suggested_gig_title' => 'I will design a minimalist luxury brand logo identity system',
                ])]]],
                'usage' => ['prompt_tokens' => 190, 'completion_tokens' => 140, 'cost' => 0.0002],
            ], 200)
            // Stage 2: FLUX.2 Klein 4B generates real PNG via modalities=['image']
            ->push([
                'model' => 'black-forest-labs/flux.2-klein-4b',
                'choices' => [['message' => ['images' => [['image_url' => ['url' => $fluxPngUri]]]]]],
                'usage' => ['cost' => 0.014],
            ], 200),
    ]);

    $resp = $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.voice-thumbnail', $gen->id), [
            'voice_transcript' => 'আমার লাক্সারি লোগো ডিজাইন গিগের জন্য একটা দারুণ গোল্ডেন থাম্বনেইল বানিয়ে দাও contact leak@evil.com whatsapp +8801712345678 <script>alert(1)</script>',
            'voice_locale' => 'bn-BD',
            'apply_suggested_title' => true,
        ])
        ->assertOk()
        ->assertJsonPath('generation.image_provider', 'openrouter_ai')
        ->assertJsonPath('generation.image_model_used', 'black-forest-labs/flux.2-klein-4b')
        ->assertJsonPath('generation.blueprint.title', 'I will design a minimalist luxury brand logo identity system');

    $gen->refresh();
    $aiCoverPath = (string) $gen->cover_image_path;

    expect($aiCoverPath)->not->toBe($initialCoverPath)
        ->and($gen->voice_transcript)->not->toContain('leak@evil.com')
        ->and(strtolower((string) $gen->voice_transcript))->not->toContain('whatsapp')
        ->and((string) $gen->voice_transcript)->not->toContain('<script>')
        ->and($gen->cover_history)->toHaveCount(2)
        ->and(Storage::disk('public')->exists($initialCoverPath))->toBeTrue()
        ->and(Storage::disk('public')->exists($aiCoverPath))->toBeTrue()
        ->and($gen->art_direction['visual_concept'])->toContain('Luxury tactile monogram');

    // Switch back to initial cover via 1-click history switcher, then switch back to AI cover
    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.cover.select', $gen->id), ['cover_path' => $initialCoverPath])
        ->assertOk()
        ->assertJsonPath('generation.image_provider', 'studio_fallback');

    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.cover.select', $gen->id), ['cover_path' => $aiCoverPath])
        ->assertOk()
        ->assertJsonPath('generation.image_provider', 'openrouter_ai');

    // Path traversal / non-owned path strictly blocked with 422
    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.cover.select', $gen->id), ['cover_path' => '../../.env'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('cover_path');

    // Convert to real Draft Gig (NEVER auto-publishes) with the verified 1280x769 AI thumbnail attached
    $conv = $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.convert', $gen->id))
        ->assertCreated();

    $gig = Gig::query()->with('media')->findOrFail((int) $conv->json('gig_id'));
    expect($gig->status)->toBe(GigStatus::Draft)
        ->and($gig->title)->toBe('I will design a minimalist luxury brand logo identity system')
        ->and($gig->media->where('type', GigMediaType::Image)->count())->toBe(1);
});

test('super admin manages lowest-cost image models without fixed temperature, verifies live image probe, and blocks non-super-admins', function () {
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);

    $superAdmin = User::query()->where('email', 'superadmin@mitlance.com')->firstOrFail();
    $admin = User::query()->where('email', 'admin@mitlance.com')->firstOrFail();
    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();

    foreach ([$admin, $seller, $buyer] as $unauthorized) {
        $this->actingAs($unauthorized)
            ->postJson(route('admin.ai-agent.test-image'))
            ->assertForbidden();
    }

    // Super Admin saves settings WITHOUT any fixed temperature field!
    $this->actingAs($superAdmin)
        ->put(route('admin.ai-agent.update'), [
            'enabled' => true,
            'api_key' => 'sk-or-v1-admin-image-probe-key-0987654321',
            'base_url' => 'https://openrouter.ai/api/v1',
            'primary_model' => 'openai/gpt-4o-mini',
            'fallback_model' => 'google/gemini-2.5-flash',
            'image_model' => 'black-forest-labs/flux.2-klein-4b',
            'fallback_image_model' => 'openai/gpt-image-2',
            'allow_builtin_fallback' => true,
            'daily_limit_per_seller' => 20,
            'daily_image_limit_per_seller' => 30,
            'max_tokens' => 2600,
            'system_guardrails' => 'Autonomous commercial visuals.',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $safe = PlatformSetting::safeAiAgentSettings();
    expect($safe['image_model'])->toBe('black-forest-labs/flux.2-klein-4b')
        ->and($safe['fallback_image_model'])->toBe('openai/gpt-image-2')
        ->and($safe['daily_image_limit_per_seller'])->toBe(30)
        ->and($safe['autonomous_sampling'])->toBeTrue()
        ->and($safe['is_ai_image_active'])->toBeTrue();

    // Live 1-click AI Image Model Verification Probe
    $probeUri = makeRealTestPngDataUri(512, 288, 30, 41, 59);
    Http::fake([
        'https://openrouter.ai/api/v1/chat/completions' => Http::response([
            'model' => 'black-forest-labs/flux.2-klein-4b',
            'choices' => [['message' => ['images' => [['image_url' => ['url' => $probeUri]]]]]],
            'usage' => ['cost' => 0.014],
        ], 200),
    ]);

    $probeResp = $this->actingAs($superAdmin)
        ->postJson(route('admin.ai-agent.test-image'), [
            'image_model' => 'black-forest-labs/flux.2-klein-4b',
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('image.model', 'black-forest-labs/flux.2-klein-4b');

    expect((string) $probeResp->json('image.preview_data_uri'))->toStartWith('data:image/png;base64,')
        ->and(AuditLog::query()->where('action', 'ai_agent.image_model_verified')->exists())->toBeTrue();
});

test('voice thumbnail endpoint enforces idor isolation, strict openrouter-only mode, daily image quota, and cleans up cover history on delete', function () {
    Storage::fake('public');
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);

    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $otherSeller = User::factory()->seller()->create(['username' => 'idor_voice_seller']);
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    // Create initial draft offline
    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.generate'), [
            'category_id' => $cat->id,
            'subcategory_id' => $sub->id,
            'service_summary' => 'edit cinematic YouTube videos with motion graphics',
        ])
        ->assertCreated();

    $gen = AiGigGeneration::query()->where('user_id', $seller->id)->latest('id')->firstOrFail();
    $firstPath = (string) $gen->cover_image_path;

    // Cross-seller IDOR strictly forbidden
    $this->actingAs($otherSeller)
        ->postJson(route('seller.ai-gigs.voice-thumbnail', $gen->id), [
            'voice_transcript' => 'Unauthorized hijack attempt on another seller thumbnail',
        ])
        ->assertForbidden();

    $this->actingAs($otherSeller)
        ->postJson(route('seller.ai-gigs.cover.select', $gen->id), [
            'cover_path' => $firstPath,
        ])
        ->assertForbidden();

    // Strict OpenRouter-only mode (allow_builtin_fallback = false): upstream 502 MUST fail with 422 instead of serving static GD template!
    configurePhase27OpenRouter([
        'allow_builtin_fallback' => false,
        'fallback_image_model' => '',
    ]);

    Http::fake([
        'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
            ->push(['error' => ['message' => 'Text skipped']], 502)
            ->push(['error' => ['message' => 'Image service unavailable']], 502),
    ]);

    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.voice-thumbnail', $gen->id), [
            'voice_transcript' => 'Cinematic dark neon video editing studio thumbnail',
            'voice_locale' => 'en-US',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('cover');

    // Add a 2nd real AI thumbnail so cover_history holds 2 files, then verify daily quota blocks 3rd run
    configurePhase27OpenRouter([
        'allow_builtin_fallback' => true,
        'daily_image_limit_per_seller' => 2,
    ]);
    $secondPng = makeRealTestPngDataUri(640, 360, 12, 74, 110);
    Http::fake([
        'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
            ->push([
                'model' => 'openai/gpt-4o-mini',
                'choices' => [['message' => ['content' => json_encode([
                    'image_prompt' => 'Cinematic 16:9 color grading suite with glowing timeline monitor, dramatic teal and amber studio lighting, zero watermark.',
                    'visual_concept' => 'Cinematic editing bay hero shot',
                    'focal_subject' => 'Timeline workstation display',
                    'lighting_mood' => 'Teal and amber cinema key light',
                    'color_palette' => 'Obsidian, cyan, warm amber',
                    'composition_style' => 'Widescreen diagonal framing',
                    'suggested_gig_title' => null,
                ])]]],
            ], 200)
            ->push([
                'model' => 'black-forest-labs/flux.2-klein-4b',
                'choices' => [['message' => ['images' => [['image_url' => ['url' => $secondPng]]]]]],
                'usage' => ['cost' => 0.014],
            ], 200),
    ]);

    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.voice-thumbnail', $gen->id), [
            'voice_transcript' => 'Cinematic color grading studio thumbnail with teal lighting',
            'voice_locale' => 'en-US',
        ])
        ->assertOk();

    $gen->refresh();
    $secondPath = (string) $gen->cover_image_path;
    expect($secondPath)->not->toBe($firstPath);

    // 3rd image today (1 initial generate + 1 voice thumbnail = 2 == daily_image_limit_per_seller) -> blocked cleanly with 422!
    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.voice-thumbnail', $gen->id), [
            'voice_transcript' => 'Third thumbnail exceeding daily seller AI image quota',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('cover');

    // Deleting draft removes BOTH active cover AND historical variant from storage cleanly
    $this->actingAs($seller)
        ->deleteJson(route('seller.ai-gigs.destroy', $gen->id))
        ->assertOk();

    expect(Storage::disk('public')->exists($firstPath))->toBeFalse()
        ->and(Storage::disk('public')->exists($secondPath))->toBeFalse();
});
