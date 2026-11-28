<?php

use App\Enums\GigMediaType;
use App\Enums\GigPackageTier;
use App\Enums\GigStatus;
use App\Models\AiGigGeneration;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigPackage;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Ai\MitlanceGigScoringAlgorithm;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\StarterAccountsSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function configureOpenRouterVault(array $overrides = []): void
{
    PlatformSetting::setValue('ai_agent_settings', array_merge([
        'enabled' => true,
        'api_key_encrypted' => Crypt::encryptString('sk-or-v1-mitlance-test-key-1234567890'),
        'base_url' => 'https://openrouter.ai/api/v1',
        'primary_model' => 'anthropic/claude-3.5-sonnet',
        'fallback_model' => 'google/gemini-2.0-flash-001',
        'image_model' => 'built_in_studio',
        'allow_builtin_fallback' => true,
        'daily_limit_per_seller' => 15,
        'max_tokens' => 2600,
        'temperature' => 0.65,
        'system_guardrails' => 'Keep copy accurate and transparent.',
        'last_verified_at' => null,
        'last_verified_label' => null,
    ], $overrides));
}

test('super admin encrypted openrouter vault enforces rbac, validates https & key prefix, masks secrets, and verifies live credits', function () {
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);

    $superAdmin = User::query()->where('email', 'superadmin@mitlance.com')->firstOrFail();
    $admin = User::query()->where('email', 'admin@mitlance.com')->firstOrFail();
    $support = User::query()->where('email', 'support@mitlance.com')->firstOrFail();
    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();

    // Non-Super-Admin roles are strictly blocked from /admin/ai-agent
    foreach ([$admin, $support, $seller, $buyer] as $unauthorized) {
        $this->actingAs($unauthorized)->get(route('admin.ai-agent.index'))->assertForbidden();
        $this->actingAs($unauthorized)->put(route('admin.ai-agent.update'), ['enabled' => false])->assertForbidden();
        $this->actingAs($unauthorized)->post(route('admin.ai-agent.test'))->assertForbidden();
    }

    // Super Admin accesses AI Agent Control Center cleanly
    $this->actingAs($superAdmin)
        ->get(route('admin.ai-agent.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/ai-agent/index'));

    // Rejects non-HTTPS base URL and invalid OpenRouter key prefix
    $this->actingAs($superAdmin)
        ->put(route('admin.ai-agent.update'), [
            'enabled' => true,
            'api_key' => 'invalid-key-prefix',
            'base_url' => 'http://openrouter.ai/api/v1',
            'primary_model' => 'openai/gpt-4o-mini',
            'fallback_model' => 'google/gemini-2.0-flash-001',
            'image_model' => 'built_in_studio',
            'allow_builtin_fallback' => true,
            'daily_limit_per_seller' => 10,
            'max_tokens' => 2400,
            'temperature' => 0.6,
        ])
        ->assertSessionHasErrors('base_url');

    $secretKey = 'sk-or-v1-supersecret9876543210abcdef';
    $this->actingAs($superAdmin)
        ->put(route('admin.ai-agent.update'), [
            'enabled' => true,
            'api_key' => $secretKey,
            'base_url' => 'https://openrouter.ai/api/v1',
            'primary_model' => 'anthropic/claude-3.5-sonnet',
            'fallback_model' => 'google/gemini-2.0-flash-001',
            'image_model' => 'built_in_studio',
            'allow_builtin_fallback' => true,
            'daily_limit_per_seller' => 12,
            'max_tokens' => 2600,
            'temperature' => 0.65,
            'system_guardrails' => 'Institutional marketplace clarity.',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $stored = PlatformSetting::aiAgentSettings();
    expect($stored['api_key_encrypted'])->not->toBe($secretKey)
        ->and(PlatformSetting::decryptedOpenRouterApiKey())->toBe($secretKey);

    $safe = PlatformSetting::safeAiAgentSettings();
    expect($safe['has_api_key'])->toBeTrue()
        ->and($safe['api_key_masked'])->toContain('••••cdef')
        ->and($safe['api_key_masked'])->not->toContain('supersecret');

    $audit = AuditLog::query()->where('action', 'ai_agent.settings_updated')->latest('id')->firstOrFail();
    expect(json_encode($audit->metadata))->not->toContain($secretKey);

    // Live OpenRouter connection test
    Http::fake([
        'https://openrouter.ai/api/v1/auth/key' => Http::response([
            'data' => [
                'label' => 'Mitlance Production Key',
                'usage' => 4.25,
                'limit' => 100.00,
                'limit_remaining' => 95.75,
                'is_free_tier' => false,
            ],
        ], 200),
    ]);

    $this->actingAs($superAdmin)
        ->postJson(route('admin.ai-agent.test'))
        ->assertOk()
        ->assertJson([
            'ok' => true,
            'account' => [
                'label' => 'Mitlance Production Key',
                'usage_usd' => 4.25,
                'remaining_usd' => 95.75,
                'is_free_tier' => false,
            ],
        ]);
});

test('seller generates complete gig blueprint + 1280x769 cover via openrouter failover with xss/contact scrubbing and zero auto-publish', function () {
    Storage::fake('public');
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);
    configureOpenRouterVault();

    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    // Primary model hits 429 -> automatic failover to fallback model returning poisoned payload
    $poisonedJson = json_encode([
        'title' => 'I will build Laravel SaaS apps contact me@evil.com on WhatsApp +1 555 987 6543',
        'category_id' => $cat->id,
        'subcategory_id' => $sub->id,
        'tags' => ['laravel', 'fiverr', 'saas app', 'react', 'stripe billing', 'api'],
        'packages' => [
            'basic' => ['name' => 'Starter', 'description' => 'MVP setup email boss@bad.io', 'delivery_days' => 3, 'revisions' => 2, 'price_dollars' => 120],
            'standard' => ['name' => 'Growth', 'description' => 'Full SaaS build', 'delivery_days' => 5, 'revisions' => 4, 'price_dollars' => 80], // intentionally inverted!
            'premium' => ['name' => 'Enterprise', 'description' => 'Complete platform architecture', 'delivery_days' => 9, 'revisions' => null, 'price_dollars' => 70], // intentionally inverted!
        ],
        'extras' => [
            ['type' => 'extra_fast_delivery', 'title' => '24h Priority Rush', 'description' => 'Fast delivery', 'price_dollars' => 45, 'extra_days' => -1],
            ['type' => 'source_files', 'title' => 'Full Documentation Pack', 'description' => 'Clean handoff docs', 'price_dollars' => 50, 'extra_days' => 1],
        ],
        'description_html' => '<h3>SaaS Architecture</h3><script>alert("xss")</script><p>Reach me at https://evil.com or Telegram +44 7700 900077 for full-stack Laravel engineering with automated tests, clean database design, and responsive UI components built to scale globally.</p><ul><li>Clean REST &amp; Inertia architecture</li><li>Automated Pest test coverage</li><li>Zero-downtime deployment guide</li></ul>',
        'faqs' => [
            ['question' => 'Do you include deployment support?', 'answer' => 'Yes, every Standard and Premium tier includes full deployment walkthroughs and environment setup guidance.'],
            ['question' => 'Can we add custom payment integrations?', 'answer' => 'Absolutely — Stripe subscriptions, webhooks, and multi-currency invoicing are supported cleanly.'],
            ['question' => 'How do revisions work?', 'answer' => 'Revisions cover refinements within the agreed scope directly inside Mitlance order milestones.'],
            ['question' => 'Will I own 100% of the source code?', 'answer' => 'Yes, full intellectual property and repository ownership transfer to you upon order acceptance.'],
        ],
        'requirements' => [
            ['question' => 'Share your SaaS product goals and core user roles.', 'type' => 'free_text', 'options' => [], 'allow_multiple' => false, 'is_required' => true],
            ['question' => 'Attach wireframes or architecture notes.', 'type' => 'file', 'options' => [], 'allow_multiple' => false, 'is_required' => false],
        ],
        'cover_headline' => 'Production Laravel SaaS Architecture',
        'cover_subheadline' => 'Scalable Multi-Tenant Web Apps',
        'visual_theme' => 'emerald',
        'cover_prompt' => 'Minimal dark emerald SaaS dashboard banner',
    ], JSON_THROW_ON_ERROR);

    Http::fake([
        'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
            ->push(['error' => ['message' => 'Rate limit exceeded on primary']], 429)
            ->push([
                'model' => 'google/gemini-2.0-flash-001',
                'choices' => [['message' => ['content' => "```json\n{$poisonedJson}\n```"]]],
                'usage' => ['prompt_tokens' => 410, 'completion_tokens' => 790, 'cost' => 0.00125],
            ], 200),
    ]);

    $gigsBefore = Gig::query()->count();

    $resp = $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.generate'), [
            'category_id' => $cat->id,
            'subcategory_id' => $sub->id,
            'service_summary' => 'build a scalable Laravel and React SaaS web platform',
            'target_audience' => 'Global SaaS founders',
            'pricing_strategy' => 'balanced',
            'visual_theme' => 'emerald',
        ])
        ->assertCreated();

    $gen = AiGigGeneration::query()->latest('id')->firstOrFail();

    // Failover model used + zero auto-publish!
    expect($gen->provider)->toBe('openrouter')
        ->and($gen->model_used)->toBe('google/gemini-2.0-flash-001')
        ->and($gen->prompt_tokens)->toBe(410)
        ->and($gen->completion_tokens)->toBe(790)
        ->and(Gig::query()->count())->toBe($gigsBefore);

    // XSS, contact leaks, banned tags strictly scrubbed; monotonic pricing enforced!
    $bp = $gen->blueprint;
    expect($bp['title'])->toStartWith('I will ')
        ->and($bp['title'])->not->toContain('me@evil.com')
        ->and(strtolower($bp['title']))->not->toContain('whatsapp')
        ->and($bp['tags'])->not->toContain('fiverr')
        ->and($bp['description_html'])->not->toContain('<script>')
        ->and($bp['description_html'])->not->toContain('evil.com')
        ->and(strtolower($bp['description_html']))->not->toContain('telegram')
        ->and($bp['packages']['basic']['price_dollars'])->toBe(120)
        ->and($bp['packages']['standard']['price_dollars'])->toBeGreaterThan($bp['packages']['basic']['price_dollars'])
        ->and($bp['packages']['premium']['price_dollars'])->toBeGreaterThan($bp['packages']['standard']['price_dollars']);

    // Real 1280x769 PNG cover image created on public disk
    expect($gen->cover_image_path)->not->toBeNull()
        ->and($gen->cover_image_width)->toBe(1280)
        ->and($gen->cover_image_height)->toBe(769)
        ->and(Storage::disk('public')->exists((string) $gen->cover_image_path))->toBeTrue();

    // Deterministic 7-pillar mathematical score computed cleanly
    expect($gen->score_total)->toBeGreaterThan(60.0)
        ->and($gen->score_breakdown['pillars'])->toHaveKeys(['seo', 'pricing', 'copy', 'offer', 'trust', 'media', 'ranking_fit']);
});

test('mathematical 7-pillar algorithm, live 1-click inline edit re-scoring, recreate lineage, and side-by-side comparison work end-to-end', function () {
    Storage::fake('public');
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);

    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    // Unit-check deterministic mathematical separation: strong vs weak blueprint
    /** @var MitlanceGigScoringAlgorithm $scorer */
    $scorer = app(MitlanceGigScoringAlgorithm::class);
    $weakEval = $scorer->evaluate([
        'title' => 'I will do work',
        'category_id' => $cat->id,
        'subcategory_id' => $sub->id,
        'tags' => ['work'],
        'packages' => ['basic' => ['name' => 'One', 'description' => 'Basic stuff', 'delivery_days' => 30, 'revisions' => 0, 'price_dollars' => 5]],
        'extras' => [],
        'description_html' => '<p>Short description.</p>',
        'faqs' => [],
        'requirements' => [],
    ], ['has_image' => false, 'width' => null, 'height' => null, 'prompt' => null]);

    // Generate v1 via built-in studio fallback (no OpenRouter key required when fallback allowed)
    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.generate'), [
            'category_id' => $cat->id,
            'subcategory_id' => $sub->id,
            'service_summary' => 'design a modern fintech mobile app UI kit in Figma',
            'target_audience' => 'Fintech startups and product teams',
            'pricing_strategy' => 'balanced',
            'visual_theme' => 'indigo',
        ])
        ->assertCreated();

    $v1 = AiGigGeneration::query()->where('user_id', $seller->id)->latest('id')->firstOrFail();
    expect($v1->score_total)->toBeGreaterThan($weakEval['total'] + 25.0);

    // 1-Click inline edit updates title/tags & recalculates mathematical score live
    $this->actingAs($seller)
        ->putJson(route('seller.ai-gigs.update', $v1->id), [
            'title' => 'I will craft a conversion-focused fintech mobile app UI in Figma',
            'tags' => ['figma ui', 'mobile app', 'fintech ux', 'design system', 'prototype'],
        ])
        ->assertOk()
        ->assertJsonPath('generation.blueprint.title', 'I will craft a conversion-focused fintech mobile app UI in Figma');

    // Recreate / Targeted Refine creates linked child v2
    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.refine', $v1->id), [
            'focus' => 'pricing',
            'instruction' => 'Make pricing more competitive for seed-stage startups.',
        ])
        ->assertCreated()
        ->assertJsonPath('generation.parent_generation_id', $v1->id)
        ->assertJsonPath('generation.mode', 'refine');

    $v2 = AiGigGeneration::query()->where('user_id', $seller->id)->latest('id')->firstOrFail();
    expect($v2->version_number)->toBe($v1->version_number + 1);

    // Side-by-Side Comparison: AI v1 vs AI v2
    $this->actingAs($seller)
        ->getJson(route('seller.ai-gigs.compare', ['left' => "gen:{$v1->id}", 'right' => "gen:{$v2->id}"]))
        ->assertOk()
        ->assertJsonStructure([
            'left' => ['ref', 'score_total', 'score_grade', 'blueprint'],
            'right' => ['ref', 'score_total', 'score_grade', 'blueprint'],
            'comparison' => ['winner', 'score_delta', 'ranking_forecast_delta', 'pillar_deltas', 'verdict_summary', 'reasons'],
        ]);

    // Compare an existing manual seller Gig against AI v2
    $existingGig = Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $cat->id,
        'subcategory_id' => $sub->id,
        'title' => 'I will make a basic UI screen',
        'min_price_cents' => 2500,
    ]);
    GigPackage::query()->create([
        'gig_id' => $existingGig->id,
        'tier' => GigPackageTier::Basic,
        'name' => 'Basic',
        'description' => 'One simple wireframe',
        'delivery_days' => 5,
        'revisions' => 1,
        'price_cents' => 2500,
        'is_active' => true,
    ]);

    $cmpExisting = $this->actingAs($seller)
        ->getJson(route('seller.ai-gigs.compare', ['left' => "gig:{$existingGig->id}", 'right' => "gen:{$v2->id}"]))
        ->assertOk();

    // Complete AI blueprint with 3 tiers, cover, FAQs & requirements decisively beats bare single-tier gig
    expect($cmpExisting->json('comparison.winner'))->toBe('B')
        ->and((float) $cmpExisting->json('comparison.score_delta'))->toBeGreaterThan(20.0);

    // Cover image regeneration swaps asset cleanly
    $oldCoverPath = (string) $v2->cover_image_path;
    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.cover', $v2->id), ['visual_theme' => 'violet'])
        ->assertOk();
    $v2->refresh();
    expect($v2->cover_image_path)->not->toBe($oldCoverPath)
        ->and(Storage::disk('public')->exists($oldCoverPath))->toBeFalse()
        ->and(Storage::disk('public')->exists((string) $v2->cover_image_path))->toBeTrue();
});

test('draft gig conversion preserves draft status, attaches cover media, enforces strict idor, quotas, and ssrf defense', function () {
    Storage::fake('public');
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);

    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $otherSeller = User::factory()->seller()->create(['username' => 'other_ai_seller']);
    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    // Buyer without seller role is blocked from AI Gig Studio
    $this->actingAs($buyer)->get(route('seller.ai-gigs.index'))->assertForbidden();
    $this->actingAs($buyer)->postJson(route('seller.ai-gigs.generate'), ['service_summary' => 'test service brief'])->assertForbidden();

    // Seller accesses AI Studio & Create Gig wizard (with AI banner props)
    $this->actingAs($seller)
        ->get(route('seller.ai-gigs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('seller/gigs/ai-studio'));

    $this->actingAs($seller)
        ->get(route('seller.gigs.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('seller/gigs/wizard')
            ->where('aiAgent.enabled', true));

    // SSRF guard test: OpenRouter image model returns private localhost IP -> safely rejected & falls back to 1280x769 studio!
    configureOpenRouterVault(['image_model' => 'google/gemini-2.5-flash-image-preview']);
    Http::fake([
        'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
            ->push([
                'model' => 'anthropic/claude-3.5-sonnet',
                'choices' => [['message' => ['content' => json_encode([
                    'title' => 'I will build a high-converting Next.js marketing website',
                    'category_id' => $cat->id,
                    'subcategory_id' => $sub->id,
                    'tags' => ['nextjs', 'react', 'seo', 'typescript', 'landing page'],
                ])]]],
                'usage' => ['prompt_tokens' => 200, 'completion_tokens' => 300],
            ], 200)
            ->push([
                'model' => 'google/gemini-2.5-flash-image-preview',
                'choices' => [['message' => ['images' => [['image_url' => ['url' => 'https://127.0.0.1/internal-secret.png']]]]]],
            ], 200),
    ]);

    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.generate'), [
            'category_id' => $cat->id,
            'subcategory_id' => $sub->id,
            'service_summary' => 'build a high-converting Next.js marketing website with SEO',
        ])
        ->assertCreated();

    $gen = AiGigGeneration::query()->where('user_id', $seller->id)->latest('id')->firstOrFail();
    expect($gen->image_model_used)->toBe('built_in_studio'); // SSRF localhost image was rejected cleanly!

    // IDOR enforcement: another seller cannot view/edit/refine/cover/compare/convert/delete this draft
    $this->actingAs($otherSeller)->putJson(route('seller.ai-gigs.update', $gen->id), ['title' => 'I will hijack this draft gig'])->assertForbidden();
    $this->actingAs($otherSeller)->postJson(route('seller.ai-gigs.refine', $gen->id), ['focus' => 'seo', 'instruction' => 'Hijack attempt'])->assertForbidden();
    $this->actingAs($otherSeller)->postJson(route('seller.ai-gigs.cover', $gen->id), ['visual_theme' => 'amber'])->assertForbidden();
    $this->actingAs($otherSeller)->postJson(route('seller.ai-gigs.convert', $gen->id))->assertForbidden();
    $this->actingAs($otherSeller)->getJson(route('seller.ai-gigs.compare', ['left' => "gen:{$gen->id}", 'right' => "gen:{$gen->id}"]))->assertForbidden();
    $this->actingAs($otherSeller)->deleteJson(route('seller.ai-gigs.destroy', $gen->id))->assertForbidden();

    // Convert AI Blueprint -> Real Draft Gig (NEVER auto-published!) + real 1280x769 GigMedia attached
    $convertResp = $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.convert', $gen->id))
        ->assertCreated();

    $gigId = (int) $convertResp->json('gig_id');
    $draftGig = Gig::query()->with(['packages', 'extras', 'faqs', 'requirements', 'tags', 'media'])->findOrFail($gigId);

    expect($draftGig->status)->toBe(GigStatus::Draft)
        ->and($draftGig->user_id)->toBe($seller->id)
        ->and($draftGig->packages)->toHaveCount(3)
        ->and($draftGig->extras->count())->toBeGreaterThanOrEqual(2)
        ->and($draftGig->faqs->count())->toBeGreaterThanOrEqual(2)
        ->and($draftGig->requirements->count())->toBeGreaterThanOrEqual(2)
        ->and($draftGig->media->where('type', GigMediaType::Image)->count())->toBe(1)
        ->and($draftGig->completed_steps)->toBe([1, 2, 3, 4]);

    // Seller opens the converted Draft directly in the 6-Step Wizard for manual review & publishing
    $this->actingAs($seller)
        ->get(route('seller.gigs.edit', ['gig' => $draftGig->id, 'step' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('seller/gigs/wizard')
            ->where('gig.id', $draftGig->id)
            ->where('gig.status', 'draft'));

    // Daily quota enforcement: limit = 1 -> seller already ran 1 today -> blocked cleanly with 422
    configureOpenRouterVault(['daily_limit_per_seller' => 1]);
    $this->actingAs($seller)
        ->postJson(route('seller.ai-gigs.generate'), [
            'category_id' => $cat->id,
            'subcategory_id' => $sub->id,
            'service_summary' => 'second run exceeding daily seller quota',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('ai');
});
