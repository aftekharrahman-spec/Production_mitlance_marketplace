<?php

namespace App\Services\Ai;

use App\Actions\Gigs\SaveGigStep1Overview;
use App\Actions\Gigs\SaveGigStep2Pricing;
use App\Actions\Gigs\SaveGigStep3Description;
use App\Actions\Gigs\SaveGigStep4Requirements;
use App\Enums\GigMediaType;
use App\Models\AiGigGeneration;
use App\Models\Category;
use App\Models\Gig;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\StorageDisks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Mitlance AI Gig Architect Agent orchestrator:
 *  - Enforces Super Admin governance, daily seller quotas, and strict ownership
 *  - Calls OpenRouter API (with primary/fallback failover) or Mitlance Built-in Studio fallback
 *  - Generates real 1280×769 cover images
 *  - Runs the deterministic 7-pillar Mathematical Scoring Algorithm against live Mitlance market data
 *  - Supports Recreate lineage, targeted section AI refinement, inline 1-click edit re-scoring,
 *    and Draft Gig conversion (NEVER auto-publishes!)
 */
class MitlanceAiGigArchitectService
{
    public function __construct(
        private readonly OpenRouterClient $openRouter,
        private readonly GigBlueprintSanitizer $sanitizer,
        private readonly GigCoverImageGenerator $coverGenerator,
        private readonly MitlanceGigScoringAlgorithm $scorer,
        private readonly SaveGigStep1Overview $step1,
        private readonly SaveGigStep2Pricing $step2,
        private readonly SaveGigStep3Description $step3,
        private readonly SaveGigStep4Requirements $step4,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{used_today: int, daily_limit: int, remaining_today: int, enabled: bool, is_ready: bool, is_openrouter_configured: bool, primary_model: string}
     */
    public function quotaSummaryFor(User $seller): array
    {
        $settings = PlatformSetting::aiAgentSettings();
        $hasKey = PlatformSetting::decryptedOpenRouterApiKey() !== null;
        $usedToday = AiGigGeneration::query()
            ->where('user_id', $seller->id)
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        $limit = $settings['daily_limit_per_seller'];

        return [
            'used_today' => $usedToday,
            'daily_limit' => $limit,
            'remaining_today' => max(0, $limit - $usedToday),
            'enabled' => $settings['enabled'],
            'is_ready' => $settings['enabled'] && ($hasKey || $settings['allow_builtin_fallback']),
            'is_openrouter_configured' => $hasKey,
            'primary_model' => $settings['primary_model'],
        ];
    }

    /**
     * Generate a brand-new Gig Blueprint (or Recreate from a previous generation / Upgrade an existing Gig).
     *
     * @param  array<string, mixed>  $preferences
     *
     * @throws ValidationException
     */
    public function generate(
        User $seller,
        array $preferences,
        ?AiGigGeneration $parent = null,
        ?Gig $sourceGig = null,
        string $mode = 'create',
    ): AiGigGeneration {
        $settings = $this->assertCanGenerate($seller);
        $hasKey = PlatformSetting::decryptedOpenRouterApiKey() !== null;

        $categoryId = is_numeric($preferences['category_id'] ?? null) ? (int) $preferences['category_id'] : null;
        $subcategoryId = is_numeric($preferences['subcategory_id'] ?? null) ? (int) $preferences['subcategory_id'] : null;

        if ($categoryId === null && $sourceGig !== null) {
            $categoryId = $sourceGig->category_id;
            $subcategoryId = $sourceGig->subcategory_id;
            $preferences['category_id'] = $categoryId;
            $preferences['subcategory_id'] = $subcategoryId;
        } elseif ($categoryId === null && $parent !== null && is_array($parent->blueprint)) {
            $categoryId = is_numeric($parent->blueprint['category_id'] ?? null) ? (int) $parent->blueprint['category_id'] : null;
            $subcategoryId = is_numeric($parent->blueprint['subcategory_id'] ?? null) ? (int) $parent->blueprint['subcategory_id'] : null;
            $preferences['category_id'] = $categoryId;
            $preferences['subcategory_id'] = $subcategoryId;
        }

        $market = $this->scorer->marketSnapshot($categoryId, $subcategoryId);
        $started = microtime(true);

        $provider = 'builtin_studio';
        $modelUsed = 'mitlance/architect-studio-v1';
        $promptTokens = 0;
        $completionTokens = 0;
        $estimatedCostMicros = 0;
        $rawBlueprint = [];

        if ($hasKey) {
            try {
                [$systemPrompt, $userPrompt] = $this->buildPrompts($seller, $preferences, $market, $parent, $sourceGig, $mode, $settings['system_guardrails']);
                $result = $this->openRouter->chatJson($systemPrompt, $userPrompt);

                $provider = 'openrouter';
                $modelUsed = $result['model'];
                $promptTokens = $result['prompt_tokens'];
                $completionTokens = $result['completion_tokens'];
                $estimatedCostMicros = $result['estimated_cost_micros'];
                $rawBlueprint = $result['data'];
            } catch (Throwable $e) {
                if (! $settings['allow_builtin_fallback']) {
                    AiGigGeneration::query()->create([
                        'user_id' => $seller->id,
                        'parent_generation_id' => $parent?->id,
                        'source_gig_id' => $sourceGig?->id,
                        'version_number' => $parent ? $parent->version_number + 1 : 1,
                        'status' => 'failed',
                        'mode' => $mode,
                        'provider' => 'openrouter',
                        'model_used' => $settings['primary_model'],
                        'preferences' => $preferences,
                        'error_message' => $e->getMessage(),
                        'latency_ms' => max(1, (int) round((microtime(true) - $started) * 1000)),
                    ]);

                    throw ValidationException::withMessages([
                        'ai' => __('OpenRouter generation failed: :msg', ['msg' => $e->getMessage()]),
                    ]);
                }

                $rawBlueprint = $this->synthesizeFallbackBlueprint($preferences, $market, $parent, $sourceGig);
            }
        } else {
            if (! $settings['allow_builtin_fallback']) {
                throw ValidationException::withMessages([
                    'ai' => __('OpenRouter API key is not configured by Super Admin yet.'),
                ]);
            }
            $rawBlueprint = $this->synthesizeFallbackBlueprint($preferences, $market, $parent, $sourceGig);
        }

        $sanitized = $this->sanitizer->sanitize($rawBlueprint, $preferences);
        $cover = $this->coverGenerator->generate($seller->id, $sanitized);
        $evaluation = $this->scorer->evaluate($sanitized, [
            'has_image' => true,
            'width' => $cover['width'],
            'height' => $cover['height'],
            'prompt' => $cover['prompt'],
        ]);

        $versionNumber = $parent !== null
            ? ($parent->version_number + 1)
            : (AiGigGeneration::query()->where('user_id', $seller->id)->count() + 1);

        /** @var AiGigGeneration $generation */
        $generation = AiGigGeneration::query()->create([
            'user_id' => $seller->id,
            'parent_generation_id' => $parent?->id,
            'source_gig_id' => $sourceGig !== null ? $sourceGig->id : $parent?->source_gig_id,
            'version_number' => $versionNumber,
            'status' => 'completed',
            'mode' => $mode,
            'provider' => $provider,
            'model_used' => $modelUsed,
            'image_model_used' => $cover['model_used'],
            'preferences' => $preferences,
            'blueprint' => $sanitized,
            'cover_image_path' => $cover['path'],
            'cover_image_disk' => $cover['disk'],
            'cover_image_width' => $cover['width'],
            'cover_image_height' => $cover['height'],
            'cover_prompt' => $cover['prompt'],
            'score_total' => $evaluation['total'],
            'score_grade' => $evaluation['grade'],
            'score_breakdown' => $evaluation,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'estimated_cost_micros' => $estimatedCostMicros,
            'latency_ms' => max(1, (int) round((microtime(true) - $started) * 1000)),
        ]);

        $this->audit->log(
            action: 'ai_gig.generated',
            summary: "Generated AI Gig blueprint v{$generation->version_number} (Score {$generation->score_total}/100, Grade {$generation->score_grade}) via {$provider}:{$modelUsed}",
            actor: $seller,
            auditable: $generation,
            metadata: [
                'mode' => $mode,
                'provider' => $provider,
                'model_used' => $modelUsed,
                'score_total' => $generation->score_total,
                'parent_generation_id' => $parent?->id,
                'source_gig_id' => $sourceGig?->id,
            ],
        );

        return $generation;
    }

    /**
     * One-click targeted AI refinement of a specific aspect (e.g. SEO title, pricing, description, FAQs)
     * creating a new child version for transparent side-by-side comparison.
     */
    public function refine(User $seller, AiGigGeneration $parent, string $focus, string $instruction): AiGigGeneration
    {
        $basePrefs = is_array($parent->preferences) ? $parent->preferences : [];
        $basePrefs['refinement_focus'] = $focus;
        $basePrefs['refinement_instruction'] = trim($instruction);

        return $this->generate(
            seller: $seller,
            preferences: $basePrefs,
            parent: $parent,
            sourceGig: $parent->sourceGig,
            mode: 'refine',
        );
    }

    /**
     * One-click inline manual edit of ANY blueprint section with instant 7-pillar mathematical re-scoring.
     *
     * @param  array<string, mixed>  $updatedBlueprint
     */
    public function updateBlueprintInline(AiGigGeneration $generation, array $updatedBlueprint): AiGigGeneration
    {
        $existing = is_array($generation->blueprint) ? $generation->blueprint : [];
        $merged = array_replace($existing, $updatedBlueprint);
        $prefs = is_array($generation->preferences) ? $generation->preferences : [];

        $sanitized = $this->sanitizer->sanitize($merged, $prefs);
        $evaluation = $this->scorer->evaluate($sanitized, [
            'has_image' => $generation->cover_image_path !== null,
            'width' => $generation->cover_image_width,
            'height' => $generation->cover_image_height,
            'prompt' => $generation->cover_prompt,
        ]);

        $generation->forceFill([
            'blueprint' => $sanitized,
            'score_total' => $evaluation['total'],
            'score_grade' => $evaluation['grade'],
            'score_breakdown' => $evaluation,
        ])->save();

        return $generation->fresh() ?? $generation;
    }

    /**
     * Regenerate a fresh 1280×769 cover image for an existing AI Gig draft and recalculate visual score.
     */
    public function regenerateCover(AiGigGeneration $generation, ?string $customPrompt = null, ?string $visualTheme = null): AiGigGeneration
    {
        $blueprint = is_array($generation->blueprint) ? $generation->blueprint : [];
        if ($visualTheme !== null && in_array($visualTheme, ['indigo', 'emerald', 'violet', 'amber', 'slate'], true)) {
            $blueprint['visual_theme'] = $visualTheme;
        }
        if ($customPrompt !== null && trim($customPrompt) !== '') {
            $blueprint['cover_prompt'] = Str::limit($this->sanitizer->scrubContacts($customPrompt), 420, '');
        }

        $oldPath = $generation->cover_image_path;
        $oldDisk = $generation->cover_image_disk;

        $cover = $this->coverGenerator->generate($generation->user_id, $blueprint, $customPrompt);
        $evaluation = $this->scorer->evaluate($blueprint, [
            'has_image' => true,
            'width' => $cover['width'],
            'height' => $cover['height'],
            'prompt' => $cover['prompt'],
        ]);

        $generation->forceFill([
            'blueprint' => $blueprint,
            'image_model_used' => $cover['model_used'],
            'cover_image_path' => $cover['path'],
            'cover_image_disk' => $cover['disk'],
            'cover_image_width' => $cover['width'],
            'cover_image_height' => $cover['height'],
            'cover_prompt' => $cover['prompt'],
            'score_total' => $evaluation['total'],
            'score_grade' => $evaluation['grade'],
            'score_breakdown' => $evaluation,
        ])->save();

        if ($oldPath !== null && $oldPath !== $cover['path']) {
            Storage::disk($oldDisk)->delete($oldPath);
        }

        return $generation->fresh() ?? $generation;
    }

    /**
     * Convert an AI Gig Blueprint into a real Mitlance Draft Gig (NEVER auto-publishes!).
     * Populates Steps 1–4 + attaches the verified 1280×769 cover image to GigMedia,
     * leaving Step 5 originality declaration & Step 6 Publish strictly for seller review.
     */
    public function convertToDraftGig(User $seller, AiGigGeneration $generation): Gig
    {
        $blueprint = is_array($generation->blueprint) ? $generation->blueprint : [];
        $sanitized = $this->sanitizer->sanitize($blueprint, is_array($generation->preferences) ? $generation->preferences : []);

        /** @var Gig $gig */
        $gig = DB::transaction(function () use ($seller, $generation, $sanitized): Gig {
            $gig = $this->step1->handle($seller, [
                'title' => $sanitized['title'],
                'category_id' => $sanitized['category_id'],
                'subcategory_id' => $sanitized['subcategory_id'],
                'service_type_id' => $sanitized['service_type_id'],
                'metadata' => $sanitized['metadata'],
                'tags' => $sanitized['tags'],
            ]);

            $gig = $this->step2->handle($gig, [
                'has_three_packages' => true,
                'packages' => $sanitized['packages'],
                'extras' => $sanitized['extras'],
            ]);

            $gig = $this->step3->handle($gig, [
                'description_html' => $sanitized['description_html'],
                'faqs' => $sanitized['faqs'],
            ]);

            $gig = $this->step4->handle($gig, [
                'requirements' => $sanitized['requirements'],
            ]);

            // Attach the verified cover image as real GigMedia
            if ($generation->cover_image_path && Storage::disk($generation->cover_image_disk)->exists($generation->cover_image_path)) {
                $targetDisk = StorageDisks::publicMedia();
                $bytes = Storage::disk($generation->cover_image_disk)->get($generation->cover_image_path);
                if (is_string($bytes) && $bytes !== '') {
                    $destPath = "gigs/{$gig->id}/image/".Str::uuid().'.png';
                    Storage::disk($targetDisk)->put($destPath, $bytes);

                    $gig->media()->create([
                        'type' => GigMediaType::Image,
                        'disk' => $targetDisk,
                        'path' => $destPath,
                        'thumbnail_path' => null,
                        'original_name' => 'mitlance-ai-cover.png',
                        'mime_type' => 'image/png',
                        'size_bytes' => strlen($bytes),
                        'width' => $generation->cover_image_width ?? GigCoverImageGenerator::WIDTH,
                        'height' => $generation->cover_image_height ?? GigCoverImageGenerator::HEIGHT,
                        'sort_order' => 0,
                    ]);
                }
            }

            // Explicitly remain Draft at Step 1 or Step 5 — NEVER auto-publish!
            $gig->forceFill(['current_step' => 5])->save();

            $generation->forceFill([
                'converted_gig_id' => $gig->id,
                'status' => 'converted',
            ])->save();

            return $gig;
        });

        $this->audit->log(
            action: 'ai_gig.converted_to_draft',
            summary: "Converted AI Gig blueprint #{$generation->id} into Draft Gig #{$gig->id} ({$gig->title})",
            actor: $seller,
            auditable: $gig,
            metadata: ['generation_id' => $generation->id, 'score_total' => $generation->score_total],
        );

        return $gig;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function assertCanGenerate(User $seller): array
    {
        $settings = PlatformSetting::aiAgentSettings();

        if (! $settings['enabled']) {
            throw ValidationException::withMessages([
                'ai' => __('The Mitlance AI Gig Architect is currently paused by the platform administrator.'),
            ]);
        }

        $usedToday = AiGigGeneration::query()
            ->where('user_id', $seller->id)
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        if ($usedToday >= $settings['daily_limit_per_seller']) {
            throw ValidationException::withMessages([
                'ai' => __('You have reached your daily limit of :limit AI Gig generations. Please refine existing drafts or try again tomorrow.', [
                    'limit' => $settings['daily_limit_per_seller'],
                ]),
            ]);
        }

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $preferences
     * @param  array<string, mixed>  $market
     * @return array{string, string}
     */
    private function buildPrompts(
        User $seller,
        array $preferences,
        array $market,
        ?AiGigGeneration $parent,
        ?Gig $sourceGig,
        string $mode,
        string $guardrails,
    ): array {
        $system = <<<PROMPT
You are the official Mitlance AI Gig Architect, a senior freelance marketplace strategist helping vetted sellers craft high-converting, mathematically optimal service listings for Mitlance.com.

STRICT RULES:
1. Return ONLY a single valid JSON object matching the exact schema below. Do not output prose outside JSON.
2. NEVER include email addresses, external URLs/domains, phone numbers, WhatsApp, Telegram, Skype, or competitor brand names (Fiverr, Upwork, Freelancer).
3. Title MUST start with "I will ", be 48–72 characters long, and pack strong buyer search intent.
4. Provide 5 clean lowercase alphanumeric search tags (2–20 chars each).
5. Provide all 3 pricing tiers (basic, standard, premium) with strict monotonic pricing (basic < standard < premium) calibrated to the live Mitlance market median provided below.
6. description_html may ONLY use <p>, <h3>, <h4>, <ul>, <li>, <strong>, <em> tags and MUST be 180–340 words long, crisp, scannable, and conversion-focused.
7. Include 2–3 profitable Gig Extras, 4–5 substantive FAQs, and 2–4 structured Buyer Intake Requirements.
8. Include cover_headline (max 50 chars), cover_subheadline (max 68 chars), visual_theme (indigo|emerald|violet|amber|slate), and cover_prompt (for 16:9 image generation).
9. Additional Super Admin Guardrails: {$guardrails}

REQUIRED JSON SCHEMA:
{
  "title": "I will ...",
  "category_id": 1,
  "subcategory_id": 2,
  "tags": ["tag one", "tag two", "tag three", "tag four", "tag five"],
  "packages": {
    "basic": {"name": "max 35 chars", "description": "max 100 chars", "delivery_days": 3, "revisions": 2, "price_dollars": 45},
    "standard": {"name": "max 35 chars", "description": "max 100 chars", "delivery_days": 5, "revisions": 4, "price_dollars": 110},
    "premium": {"name": "max 35 chars", "description": "max 100 chars", "delivery_days": 9, "revisions": null, "price_dollars": 240}
  },
  "extras": [
    {"type": "extra_fast_delivery", "title": "max 40 chars", "description": "max 120 chars", "price_dollars": 35, "extra_days": -1},
    {"type": "source_files", "title": "max 40 chars", "description": "max 120 chars", "price_dollars": 40, "extra_days": 1}
  ],
  "description_html": "<h3>...</h3><p>...</p><ul><li>...</li></ul>",
  "faqs": [{"question": "...", "answer": "..."}],
  "requirements": [{"question": "...", "type": "free_text", "options": [], "allow_multiple": false, "is_required": true}],
  "cover_headline": "...",
  "cover_subheadline": "...",
  "visual_theme": "indigo",
  "cover_prompt": "..."
}
PROMPT;

        $context = [
            'mode' => $mode,
            'seller' => [
                'name' => $seller->name,
                'level' => $seller->sellerLevel()->label(),
            ],
            'preferences' => $preferences,
            'live_mitlance_market' => [
                'category' => $market['category_name'],
                'subcategory' => $market['subcategory_name'],
                'median_basic_price_dollars' => (int) round($market['median_basic_price_cents'] / 100),
                'q1_price_dollars' => (int) round($market['q1_price_cents'] / 100),
                'q3_price_dollars' => (int) round($market['q3_price_cents'] / 100),
                'avg_delivery_days' => $market['avg_delivery_days'],
                'competition_level' => $market['competition_level'],
                'top_category_keywords' => $market['top_keywords'],
            ],
        ];

        if ($parent !== null && is_array($parent->blueprint)) {
            $context['previous_draft_to_improve'] = $parent->blueprint;
            $context['previous_score_summary'] = [
                'total' => $parent->score_total,
                'grade' => $parent->score_grade,
                'top_improvements' => $parent->score_breakdown['improvements'] ?? [],
            ];
        } elseif ($sourceGig !== null) {
            $extracted = $this->scorer->blueprintFromGig($sourceGig);
            $context['existing_gig_to_upgrade'] = $extracted['blueprint'];
        }

        $userPrompt = "Generate an optimized Mitlance Gig Blueprint using this structured context:\n".json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return [$system, $userPrompt];
    }

    /**
     * Domain-aware structured blueprint synthesizer used when Super Admin allows built-in fallback
     * (e.g. before adding an OpenRouter key or in offline/sandbox verification).
     *
     * @param  array<string, mixed>  $preferences
     * @param  array<string, mixed>  $market
     * @return array<string, mixed>
     */
    private function synthesizeFallbackBlueprint(
        array $preferences,
        array $market,
        ?AiGigGeneration $parent,
        ?Gig $sourceGig,
    ): array {
        $serviceTopic = trim((string) ($preferences['service_summary'] ?? ''));
        $targetBuyer = trim((string) ($preferences['target_audience'] ?? 'startups and growing global brands'));
        $deliverables = trim((string) ($preferences['key_deliverables'] ?? 'production-ready implementation, source files, and launch QA'));
        $pricingStyle = strtolower(trim((string) ($preferences['pricing_strategy'] ?? 'balanced')));
        $turnaround = strtolower(trim((string) ($preferences['turnaround_speed'] ?? 'standard')));
        $tone = strtolower(trim((string) ($preferences['brand_tone'] ?? 'executive')));
        $differentiator = trim((string) ($preferences['differentiator'] ?? 'clean architecture, transparent milestones, and dedicated post-delivery polish'));
        $refinement = trim((string) ($preferences['refinement_instruction'] ?? ''));
        $visualTheme = (string) ($preferences['visual_theme'] ?? 'indigo');

        $category = is_numeric($preferences['category_id'] ?? null)
            ? Category::query()->find((int) $preferences['category_id'])
            : Category::query()->where('level', 1)->where('is_active', true)->orderBy('sort_order')->first();

        $subcategory = is_numeric($preferences['subcategory_id'] ?? null)
            ? Category::query()->find((int) $preferences['subcategory_id'])
            : ($category ? Category::query()->where('parent_id', $category->id)->where('level', 2)->where('is_active', true)->orderBy('sort_order')->first() : null);

        if ($serviceTopic === '' && $sourceGig !== null) {
            $serviceTopic = preg_replace('/^I will\s+/i', '', $sourceGig->title) ?? $sourceGig->title;
        } elseif ($serviceTopic === '' && $parent !== null && is_array($parent->blueprint)) {
            $serviceTopic = preg_replace('/^I will\s+/i', '', (string) ($parent->blueprint['title'] ?? '')) ?? '';
        }

        if ($serviceTopic === '') {
            $serviceTopic = 'design and build a high-converting '.($subcategory !== null ? $subcategory->name : 'digital solution');
        }

        $medianDollars = max(25, (int) round($market['median_basic_price_cents'] / 100));
        $multiplier = match ($pricingStyle) {
            'competitive', 'budget' => 0.85,
            'premium', 'enterprise' => 1.30,
            default => 1.00,
        };
        if ($parent !== null && str_contains(strtolower($refinement), 'competitive')) {
            $multiplier = 0.92;
        }

        $basicPrice = max(15, (int) (round(($medianDollars * $multiplier) / 5) * 5));
        $standardPrice = max($basicPrice + 30, (int) (round(($basicPrice * 2.1) / 5) * 5));
        $premiumPrice = max($standardPrice + 60, (int) (round(($standardPrice * 2.15) / 5) * 5));

        $bDays = $turnaround === 'express' ? 2 : ($turnaround === 'thorough' ? 4 : 3);
        $sDays = $bDays + 3;
        $pDays = $sDays + 4;

        $shortTopic = Str::limit($this->sanitizer->scrubContacts($serviceTopic), 52, '');
        $titleVariant = $parent !== null ? 'I will architect & deliver '.$shortTopic : 'I will '.$shortTopic.' for '.Str::limit($this->sanitizer->scrubContacts($targetBuyer), 22, '');
        if (mb_strlen($titleVariant) > 74) {
            $titleVariant = 'I will '.$shortTopic;
        }

        $topKw = array_slice($market['top_keywords'], 0, 5);
        $topicTokens = array_values(array_filter(
            preg_split('/[^a-zA-Z0-9]+/', strtolower($shortTopic), -1, PREG_SPLIT_NO_EMPTY) ?: [],
            fn (string $w): bool => strlen($w) >= 3,
        ));
        $tags = array_slice(array_values(array_unique(array_merge($topicTokens, $topKw))), 0, 5);

        $toneIntro = match ($tone) {
            'friendly' => 'Looking for a reliable specialist who makes your project effortless from kickoff to launch?',
            'technical' => 'Built with engineering rigor, measurable benchmarks, and clean maintainable architecture.',
            default => 'Designed for discerning teams who expect institutional quality, speed, and zero guesswork.',
        };

        $refinementNote = $refinement !== ''
            ? '<p><strong>Tailored Enhancement:</strong> '.e($this->sanitizer->scrubContacts($refinement)).'</p>'
            : '';

        $descHtml = '<h3>Transform Your Vision Into Production Results</h3>'
            .'<p>'.e($toneIntro).' I specialize in '.e($this->sanitizer->scrubContacts($serviceTopic)).' tailored specifically for '.e($this->sanitizer->scrubContacts($targetBuyer)).'.</p>'
            .$refinementNote
            .'<h4>What Is Included In Every Order</h4>'
            .'<ul>'
            .'<li><strong>Core Deliverables:</strong> '.e($this->sanitizer->scrubContacts($deliverables)).'.</li>'
            .'<li><strong>Competitive Edge:</strong> '.e($this->sanitizer->scrubContacts($differentiator)).'.</li>'
            .'<li><strong>Structured QA &amp; Handoff:</strong> Thorough verification, clean documentation, and responsive milestone updates inside Mitlance.</li>'
            .'<li><strong>Transparent Pricing Tiers:</strong> Pick Starter for rapid validation, Growth for full production, or Enterprise for end-to-end scale.</li>'
            .'</ul>'
            .'<h4>My 3-Step Delivery Process</h4>'
            .'<ol>'
            .'<li><strong>Discovery &amp; Alignment:</strong> We review your onboarding brief and lock scope, timeline, and success metrics.</li>'
            .'<li><strong>Focused Execution:</strong> I build and refine your deliverables with clear progress check-ins along the way.</li>'
            .'<li><strong>Review &amp; Launch Handoff:</strong> You inspect the work, request any included refinements, and accept delivery under Mitlance Escrow protection.</li>'
            .'</ol>'
            .'<p><strong>Ready to ship faster?</strong> Choose your preferred package or message me on Mitlance with your brief to get started today.</p>';

        return [
            'title' => $titleVariant,
            'category_id' => $category?->id,
            'subcategory_id' => $subcategory?->id,
            'tags' => $tags,
            'packages' => [
                'basic' => [
                    'name' => 'Starter Launch',
                    'description' => 'Essential deliverable scoped for fast validation and clean execution.',
                    'delivery_days' => $bDays,
                    'revisions' => 2,
                    'price_dollars' => $basicPrice,
                ],
                'standard' => [
                    'name' => 'Growth Professional',
                    'description' => 'Full production deliverable with extended polish, QA, and source files.',
                    'delivery_days' => $sDays,
                    'revisions' => 4,
                    'price_dollars' => $standardPrice,
                ],
                'premium' => [
                    'name' => 'Enterprise Flagship',
                    'description' => 'End-to-end flagship build, priority turnaround, and full launch support.',
                    'delivery_days' => $pDays,
                    'revisions' => null,
                    'price_dollars' => $premiumPrice,
                ],
            ],
            'extras' => [
                [
                    'type' => 'extra_fast_delivery',
                    'title' => 'Express Priority Turnaround',
                    'description' => 'Accelerate your delivery window with dedicated priority queue placement.',
                    'price_dollars' => max(15, (int) round($basicPrice * 0.45)),
                    'extra_days' => -1,
                ],
                [
                    'type' => 'source_files',
                    'title' => 'Editable Source & Docs Pack',
                    'description' => 'Complete editable source assets and handoff documentation for your team.',
                    'price_dollars' => max(20, (int) round($basicPrice * 0.50)),
                    'extra_days' => 1,
                ],
                [
                    'type' => 'commercial_use',
                    'title' => 'Extended Commercial License',
                    'description' => 'Full worldwide commercial rights across web, product, and marketing channels.',
                    'price_dollars' => max(25, (int) round($basicPrice * 0.60)),
                    'extra_days' => 0,
                ],
            ],
            'description_html' => $descHtml,
            'faqs' => [
                [
                    'question' => 'What information do you need before starting my order?',
                    'answer' => 'Right after checkout you will see a short onboarding questionnaire asking for your objectives, target audience, and reference materials.',
                ],
                [
                    'question' => 'Which package should I pick if I am unsure about scope?',
                    'answer' => 'Growth Professional fits most businesses looking for a complete launch-ready solution. Feel free to message me on Mitlance for a tailored recommendation.',
                ],
                [
                    'question' => 'Are revisions included if I want adjustments?',
                    'answer' => 'Yes! Starter includes 2 revision rounds, Growth includes 4 rounds, and Enterprise includes unlimited refinements within the agreed scope.',
                ],
                [
                    'question' => 'Do I own full rights to the completed deliverables?',
                    'answer' => 'Absolutely. Once the order is accepted through Mitlance Escrow, all finalized deliverables and agreed rights transfer directly to you.',
                ],
            ],
            'requirements' => [
                [
                    'question' => 'Briefly describe your brand, target buyer, and the primary goal for this project.',
                    'type' => 'free_text',
                    'options' => [],
                    'allow_multiple' => false,
                    'is_required' => true,
                ],
                [
                    'question' => 'Which visual direction best matches your brand?',
                    'type' => 'multiple_choice',
                    'options' => ['Minimal & Executive', 'Bold & High-Contrast', 'Clean SaaS Modern', 'Editorial & Luxury'],
                    'allow_multiple' => false,
                    'is_required' => true,
                ],
                [
                    'question' => 'Attach any brand guidelines, specifications, or reference files (optional).',
                    'type' => 'file',
                    'options' => [],
                    'allow_multiple' => false,
                    'is_required' => false,
                ],
            ],
            'cover_headline' => Str::limit(ucfirst($shortTopic), 48, ''),
            'cover_subheadline' => ($subcategory !== null ? $subcategory->name : 'Pro Service')." · Starting at \${$basicPrice}",
            'visual_theme' => $visualTheme,
            'cover_prompt' => "Clean, high-resolution 16:9 commercial marketplace thumbnail for {$shortTopic}, modern editorial SaaS visual aesthetic, crisp studio lighting, zero text watermarks.",
        ];
    }
}
