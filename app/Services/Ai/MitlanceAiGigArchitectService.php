<?php

namespace App\Services\Ai;

use App\Actions\Gigs\SaveGigStep1Overview;
use App\Actions\Gigs\SaveGigStep2Pricing;
use App\Actions\Gigs\SaveGigStep3Description;
use App\Actions\Gigs\SaveGigStep4Requirements;
use App\Enums\GigMediaType;
use App\Models\AiGigGeneration;
use App\Models\AuditLog;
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
 * Mitlance AI Gig Architect & Voice-Guided AI Thumbnail Orchestrator:
 *  - Enforces Super Admin governance, daily seller blueprint & image quotas, and strict ownership
 *  - Calls OpenRouter API (with autonomous sampling + primary/fallback failover)
 *  - Generates real 1280×769 OpenRouter AI thumbnails guided by bilingual voice art direction
 *  - Runs the deterministic 7-pillar Mathematical Scoring Algorithm against live Mitlance market data
 *  - Preserves up to 6 switchable AI thumbnail variants per draft & converts strictly to Draft Gig (NEVER auto-publishes!)
 */
class MitlanceAiGigArchitectService
{
    private const MAX_COVER_HISTORY = 6;

    public function __construct(
        private readonly OpenRouterClient $openRouter,
        private readonly GigBlueprintSanitizer $sanitizer,
        private readonly ThumbnailArtDirectorService $artDirector,
        private readonly GigCoverImageGenerator $coverGenerator,
        private readonly MitlanceGigScoringAlgorithm $scorer,
        private readonly SaveGigStep1Overview $step1,
        private readonly SaveGigStep2Pricing $step2,
        private readonly SaveGigStep3Description $step3,
        private readonly SaveGigStep4Requirements $step4,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{
     *     used_today: int,
     *     daily_limit: int,
     *     remaining_today: int,
     *     image_used_today: int,
     *     daily_image_limit: int,
     *     image_remaining_today: int,
     *     enabled: bool,
     *     is_ready: bool,
     *     is_openrouter_configured: bool,
     *     is_ai_image_active: bool,
     *     primary_model: string,
     *     image_model: string,
     *     fallback_image_model: string
     * }
     */
    public function quotaSummaryFor(User $seller): array
    {
        $settings = PlatformSetting::aiAgentSettings();
        $hasKey = PlatformSetting::decryptedOpenRouterApiKey() !== null;
        $startOfDay = now()->startOfDay();

        $usedToday = AiGigGeneration::query()
            ->where('user_id', $seller->id)
            ->where('created_at', '>=', $startOfDay)
            ->count();

        $voiceImageRunsToday = AuditLog::query()
            ->where('actor_id', $seller->id)
            ->where('action', 'ai_gig.voice_thumbnail_generated')
            ->where('created_at', '>=', $startOfDay)
            ->count();

        $imageUsedToday = $usedToday + $voiceImageRunsToday;
        $limit = $settings['daily_limit_per_seller'];
        $imageLimit = $settings['daily_image_limit_per_seller'];

        return [
            'used_today' => $usedToday,
            'daily_limit' => $limit,
            'remaining_today' => max(0, $limit - $usedToday),
            'image_used_today' => $imageUsedToday,
            'daily_image_limit' => $imageLimit,
            'image_remaining_today' => max(0, $imageLimit - $imageUsedToday),
            'enabled' => $settings['enabled'],
            'is_ready' => $settings['enabled'] && ($hasKey || $settings['allow_builtin_fallback']),
            'is_openrouter_configured' => $hasKey,
            'is_ai_image_active' => $hasKey && $settings['image_model'] !== 'built_in_studio',
            'primary_model' => $settings['primary_model'],
            'image_model' => $settings['image_model'],
            'fallback_image_model' => $settings['fallback_image_model'],
        ];
    }

    /**
     * Generate a brand-new Gig Blueprint (or Recreate from a previous generation / Upgrade an existing Gig)
     * plus a real autonomous AI thumbnail (optionally guided by seller voice input).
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

        $rawVoice = is_string($preferences['voice_transcript'] ?? null) ? trim($preferences['voice_transcript']) : '';
        $cleanVoice = $rawVoice !== '' ? $this->artDirector->sanitizeVoiceInput($rawVoice) : null;
        $voiceLocale = is_string($preferences['voice_locale'] ?? null) && trim($preferences['voice_locale']) !== ''
            ? Str::limit(trim($preferences['voice_locale']), 16, '')
            : null;
        if ($cleanVoice !== null) {
            $preferences['voice_transcript'] = $cleanVoice;
        }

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
                        'image_provider' => 'studio_fallback',
                        'preferences' => $preferences,
                        'voice_transcript' => $cleanVoice,
                        'voice_locale' => $voiceLocale,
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
        $artDirection = $this->extractOrSynthesizeArtDirection($rawBlueprint, $sanitized, $cleanVoice);

        $cover = $this->coverGenerator->generate(
            userId: $seller->id,
            blueprint: $sanitized,
            customPrompt: $artDirection['image_prompt'],
            artDirection: $artDirection,
        );
        $estimatedCostMicros += $cover['estimated_cost_micros'];

        $evaluation = $this->scorer->evaluate($sanitized, [
            'has_image' => true,
            'width' => $cover['width'],
            'height' => $cover['height'],
            'prompt' => $cover['prompt'],
            'image_provider' => $cover['image_provider'],
        ]);

        $versionNumber = $parent !== null
            ? ($parent->version_number + 1)
            : (AiGigGeneration::query()->where('user_id', $seller->id)->count() + 1);

        $initialHistory = [
            $this->makeCoverHistoryEntry($cover, $cleanVoice, $artDirection),
        ];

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
            'image_provider' => $cover['image_provider'],
            'preferences' => $preferences,
            'voice_transcript' => $cleanVoice,
            'voice_locale' => $voiceLocale,
            'blueprint' => $sanitized,
            'cover_image_path' => $cover['path'],
            'cover_image_disk' => $cover['disk'],
            'cover_image_width' => $cover['width'],
            'cover_image_height' => $cover['height'],
            'cover_prompt' => $cover['prompt'],
            'art_direction' => $artDirection,
            'cover_history' => $initialHistory,
            'score_total' => $evaluation['total'],
            'score_grade' => $evaluation['grade'],
            'score_breakdown' => $evaluation,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'estimated_cost_micros' => $estimatedCostMicros,
            'latency_ms' => max(1, (int) round((microtime(true) - $started) * 1000)),
            'image_error' => $cover['image_error'],
        ]);

        $this->audit->log(
            action: 'ai_gig.generated',
            summary: "Generated AI Gig blueprint v{$generation->version_number} (Score {$generation->score_total}/100, Grade {$generation->score_grade}) via {$provider}:{$modelUsed} [Image: {$cover['image_provider']}:{$cover['model_used']}]",
            actor: $seller,
            auditable: $generation,
            metadata: [
                'mode' => $mode,
                'provider' => $provider,
                'model_used' => $modelUsed,
                'image_provider' => $cover['image_provider'],
                'image_model_used' => $cover['model_used'],
                'has_voice_brief' => $cleanVoice !== null,
                'score_total' => $generation->score_total,
                'parent_generation_id' => $parent?->id,
                'source_gig_id' => $sourceGig?->id,
            ],
        );

        return $generation;
    }

    /**
     * Dedicated 2-Stage Voice-Guided AI Thumbnail Pipeline:
     *  Stage 1: Bilingual (Bengali / English) Voice -> Autonomous AI Art Director brief (+ optional polished gig title)
     *  Stage 2: Lowest-cost OpenRouter AI Image Model -> Verified 1280×769 PNG persisted & added to cover_history
     *
     * @throws ValidationException
     */
    public function generateVoiceThumbnail(
        User $seller,
        AiGigGeneration $generation,
        string $voiceTranscript,
        ?string $voiceLocale = null,
        ?string $preferredTitle = null,
        ?string $categoryHint = null,
        bool $applySuggestedTitle = false,
    ): AiGigGeneration {
        $this->assertCanGenerateImage($seller);

        $blueprint = is_array($generation->blueprint) ? $generation->blueprint : [];
        $currentTitle = $preferredTitle !== null && trim($preferredTitle) !== ''
            ? trim($preferredTitle)
            : (string) ($blueprint['title'] ?? 'Professional Marketplace Service');
        $categoryName = $categoryHint !== null && trim($categoryHint) !== ''
            ? trim($categoryHint)
            : (string) ($blueprint['category_name'] ?? 'Digital Services');
        $subcategoryName = is_string($blueprint['subcategory_name'] ?? null) ? $blueprint['subcategory_name'] : null;

        // Stage 1: Autonomous AI Art Director processes voice transcript
        $direction = $this->artDirector->direct(
            gigTitle: $currentTitle,
            categoryName: $categoryName,
            subcategoryName: $subcategoryName,
            voiceTranscript: $voiceTranscript,
            voiceLocale: $voiceLocale,
            context: [
                'tags' => array_slice(is_array($blueprint['tags'] ?? null) ? $blueprint['tags'] : [], 0, 5),
                'starting_price_usd' => $blueprint['packages']['basic']['price_dollars'] ?? null,
            ],
        );

        if ($applySuggestedTitle && $direction['suggested_gig_title'] !== null) {
            $blueprint['title'] = $direction['suggested_gig_title'];
            $blueprint = $this->sanitizer->sanitize($blueprint, is_array($generation->preferences) ? $generation->preferences : []);
        } elseif ($preferredTitle !== null && trim($preferredTitle) !== '' && $applySuggestedTitle) {
            $blueprint['title'] = trim($preferredTitle);
            $blueprint = $this->sanitizer->sanitize($blueprint, is_array($generation->preferences) ? $generation->preferences : []);
        }

        $artDirectionMeta = [
            'image_prompt' => $direction['image_prompt'],
            'visual_concept' => $direction['visual_concept'],
            'focal_subject' => $direction['focal_subject'],
            'lighting_mood' => $direction['lighting_mood'],
            'color_palette' => $direction['color_palette'],
            'composition_style' => $direction['composition_style'],
            'suggested_gig_title' => $direction['suggested_gig_title'],
            'director_model' => $direction['director_model'],
        ];

        $blueprint['cover_prompt'] = Str::limit($direction['image_prompt'], 420, '');

        // Stage 2: OpenRouter AI Image Model renders real 1280×769 commercial thumbnail
        $cover = $this->coverGenerator->generate(
            userId: $seller->id,
            blueprint: $blueprint,
            customPrompt: $direction['image_prompt'],
            artDirection: $artDirectionMeta,
        );

        $evaluation = $this->scorer->evaluate($blueprint, [
            'has_image' => true,
            'width' => $cover['width'],
            'height' => $cover['height'],
            'prompt' => $cover['prompt'],
            'image_provider' => $cover['image_provider'],
        ]);

        // Preserve thumbnail version history (max 6 variants) so sellers can switch in 1 click
        $history = is_array($generation->cover_history) ? $generation->cover_history : [];
        if ($history === [] && $generation->cover_image_path !== null) {
            $history[] = [
                'path' => $generation->cover_image_path,
                'disk' => $generation->cover_image_disk,
                'width' => $generation->cover_image_width ?? GigCoverImageGenerator::WIDTH,
                'height' => $generation->cover_image_height ?? GigCoverImageGenerator::HEIGHT,
                'model_used' => $generation->image_model_used ?? 'built_in_studio',
                'image_provider' => $generation->image_provider,
                'prompt' => $generation->cover_prompt,
                'voice_transcript' => $generation->voice_transcript,
                'art_direction' => $generation->art_direction,
                'created_at' => $generation->updated_at?->toIso8601String() ?? now()->toIso8601String(),
            ];
        }

        array_unshift($history, $this->makeCoverHistoryEntry($cover, $direction['clean_voice_transcript'], $artDirectionMeta));

        // Deduplicate by path & evict beyond MAX_COVER_HISTORY cleanly from disk
        $kept = [];
        $seenPaths = [];
        /** @var list<array{path: string, disk: string}> $evicted */
        $evicted = [];
        foreach ($history as $item) {
            $p = is_string($item['path'] ?? null) ? $item['path'] : '';
            if ($p === '' || isset($seenPaths[$p])) {
                continue;
            }
            $seenPaths[$p] = true;
            if (count($kept) < self::MAX_COVER_HISTORY) {
                $kept[] = $item;
            } else {
                $d = is_string($item['disk'] ?? null) && $item['disk'] !== '' ? $item['disk'] : $generation->cover_image_disk;
                $evicted[] = ['path' => $p, 'disk' => $d];
            }
        }

        foreach ($evicted as $old) {
            if ($old['path'] !== $cover['path']) {
                Storage::disk($old['disk'])->delete($old['path']);
            }
        }

        $generation->forceFill([
            'blueprint' => $blueprint,
            'voice_transcript' => $direction['clean_voice_transcript'],
            'voice_locale' => $voiceLocale !== null && trim($voiceLocale) !== '' ? Str::limit(trim($voiceLocale), 16, '') : $generation->voice_locale,
            'image_model_used' => $cover['model_used'],
            'image_provider' => $cover['image_provider'],
            'cover_image_path' => $cover['path'],
            'cover_image_disk' => $cover['disk'],
            'cover_image_width' => $cover['width'],
            'cover_image_height' => $cover['height'],
            'cover_prompt' => $cover['prompt'],
            'art_direction' => $artDirectionMeta,
            'cover_history' => $kept,
            'image_error' => $cover['image_error'],
            'prompt_tokens' => $generation->prompt_tokens + $direction['prompt_tokens'],
            'completion_tokens' => $generation->completion_tokens + $direction['completion_tokens'],
            'estimated_cost_micros' => $generation->estimated_cost_micros + $direction['estimated_cost_micros'] + $cover['estimated_cost_micros'],
            'score_total' => $evaluation['total'],
            'score_grade' => $evaluation['grade'],
            'score_breakdown' => $evaluation,
        ])->save();

        $this->audit->log(
            action: 'ai_gig.voice_thumbnail_generated',
            summary: "Generated voice-guided AI thumbnail for draft #{$generation->id} via {$cover['image_provider']}:{$cover['model_used']}",
            actor: $seller,
            auditable: $generation,
            metadata: [
                'voice_locale' => $voiceLocale,
                'image_provider' => $cover['image_provider'],
                'image_model_used' => $cover['model_used'],
                'director_model' => $direction['director_model'],
                'applied_suggested_title' => $applySuggestedTitle && $direction['suggested_gig_title'] !== null,
            ],
        );

        return $generation->fresh() ?? $generation;
    }

    /**
     * Switch the active cover image to a previously generated thumbnail stored in this draft's cover_history.
     *
     * @throws ValidationException
     */
    public function selectCoverFromHistory(AiGigGeneration $generation, string $coverPath): AiGigGeneration
    {
        $history = is_array($generation->cover_history) ? $generation->cover_history : [];
        $matched = null;
        foreach ($history as $entry) {
            if (is_string($entry['path'] ?? null) && $entry['path'] === $coverPath) {
                $matched = $entry;
                break;
            }
        }

        if ($matched === null) {
            throw ValidationException::withMessages([
                'cover_path' => __('The selected thumbnail variant does not belong to this draft.'),
            ]);
        }

        $disk = is_string($matched['disk'] ?? null) && $matched['disk'] !== ''
            ? $matched['disk']
            : $generation->cover_image_disk;

        if (! Storage::disk($disk)->exists($coverPath)) {
            throw ValidationException::withMessages([
                'cover_path' => __('The selected thumbnail file is no longer available on storage.'),
            ]);
        }

        $blueprint = is_array($generation->blueprint) ? $generation->blueprint : [];
        $provider = is_string($matched['image_provider'] ?? null) ? $matched['image_provider'] : 'openrouter_ai';
        $width = (int) ($matched['width'] ?? GigCoverImageGenerator::WIDTH);
        $height = (int) ($matched['height'] ?? GigCoverImageGenerator::HEIGHT);
        $prompt = is_string($matched['prompt'] ?? null) ? $matched['prompt'] : $generation->cover_prompt;

        $evaluation = $this->scorer->evaluate($blueprint, [
            'has_image' => true,
            'width' => $width,
            'height' => $height,
            'prompt' => $prompt,
            'image_provider' => $provider,
        ]);

        $generation->forceFill([
            'cover_image_path' => $coverPath,
            'cover_image_disk' => $disk,
            'cover_image_width' => $width,
            'cover_image_height' => $height,
            'image_model_used' => is_string($matched['model_used'] ?? null) ? $matched['model_used'] : $generation->image_model_used,
            'image_provider' => $provider,
            'cover_prompt' => $prompt,
            'art_direction' => is_array($matched['art_direction'] ?? null) ? $matched['art_direction'] : $generation->art_direction,
            'score_total' => $evaluation['total'],
            'score_grade' => $evaluation['grade'],
            'score_breakdown' => $evaluation,
        ])->save();

        return $generation->fresh() ?? $generation;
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
            'image_provider' => $generation->image_provider,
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
            'image_provider' => $cover['image_provider'],
        ]);

        // Keep cover_history synchronized (replacing old entry so deleted file is never referenced)
        $history = array_values(array_filter(
            is_array($generation->cover_history) ? $generation->cover_history : [],
            fn (array $item): bool => ($item['path'] ?? null) !== $oldPath,
        ));
        array_unshift($history, $this->makeCoverHistoryEntry($cover, $generation->voice_transcript, $generation->art_direction));
        $history = array_slice($history, 0, self::MAX_COVER_HISTORY);

        $generation->forceFill([
            'blueprint' => $blueprint,
            'image_model_used' => $cover['model_used'],
            'image_provider' => $cover['image_provider'],
            'cover_image_path' => $cover['path'],
            'cover_image_disk' => $cover['disk'],
            'cover_image_width' => $cover['width'],
            'cover_image_height' => $cover['height'],
            'cover_prompt' => $cover['prompt'],
            'cover_history' => $history,
            'image_error' => $cover['image_error'],
            'estimated_cost_micros' => $generation->estimated_cost_micros + $cover['estimated_cost_micros'],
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
            metadata: [
                'generation_id' => $generation->id,
                'score_total' => $generation->score_total,
                'image_provider' => $generation->image_provider,
                'image_model_used' => $generation->image_model_used,
            ],
        );

        return $gig;
    }

    /**
     * @param  array<string, mixed>  $rawBlueprint
     * @param  array<string, mixed>  $sanitized
     * @return array<string, mixed>
     */
    private function extractOrSynthesizeArtDirection(array $rawBlueprint, array $sanitized, ?string $cleanVoice): array
    {
        $rawDir = is_array($rawBlueprint['art_direction'] ?? null) ? $rawBlueprint['art_direction'] : null;

        if ($rawDir !== null && is_string($rawDir['image_prompt'] ?? null) && mb_strlen(trim($rawDir['image_prompt'])) >= 30) {
            return [
                'image_prompt' => Str::limit($this->sanitizer->scrubContacts(trim($rawDir['image_prompt'])), 900, ''),
                'visual_concept' => Str::limit($this->sanitizer->scrubContacts((string) ($rawDir['visual_concept'] ?? 'Autonomous AI commercial thumbnail concept')), 220, ''),
                'focal_subject' => Str::limit($this->sanitizer->scrubContacts((string) ($rawDir['focal_subject'] ?? $sanitized['title'])), 160, ''),
                'lighting_mood' => Str::limit($this->sanitizer->scrubContacts((string) ($rawDir['lighting_mood'] ?? 'Studio rim lighting with crisp depth')), 140, ''),
                'color_palette' => Str::limit($this->sanitizer->scrubContacts((string) ($rawDir['color_palette'] ?? 'Autonomous category-matched palette')), 140, ''),
                'composition_style' => Str::limit($this->sanitizer->scrubContacts((string) ($rawDir['composition_style'] ?? '16:9 rule-of-thirds commercial hero showcase')), 140, ''),
            ];
        }

        // Synthesize structured art direction cleanly without making a redundant 2nd OpenRouter text call during generate()
        $prompt = (string) ($sanitized['cover_prompt'] ?? '');
        if ($cleanVoice !== null && $cleanVoice !== '') {
            $prompt = "Award-winning 16:9 commercial marketplace thumbnail for {$sanitized['category_name']} ({$sanitized['subcategory_name']}): {$sanitized['title']}. Seller voice visual brief: {$cleanVoice}. Autonomous lighting, harmonious bespoke palette, ultra-clean commercial hero visual, zero text clutter, zero watermarks.";
        }

        return [
            'image_prompt' => Str::limit($prompt, 900, ''),
            'visual_concept' => Str::limit('Autonomous commercial visual for '.($sanitized['subcategory_name'] ?: $sanitized['category_name']), 220, ''),
            'focal_subject' => Str::limit((string) ($sanitized['cover_headline'] ?? $sanitized['title']), 160, ''),
            'lighting_mood' => 'Crisp commercial studio lighting with controlled depth',
            'color_palette' => 'Autonomous niche-calibrated editorial palette',
            'composition_style' => '16:9 widescreen hero composition with rule-of-thirds balance',
        ];
    }

    /**
     * @param  array{path: string, disk: string, width: int, height: int, model_used: string, image_provider: string, prompt: string}  $cover
     * @param  array<string, mixed>|null  $artDirection
     * @return array<string, mixed>
     */
    private function makeCoverHistoryEntry(array $cover, ?string $voiceTranscript, ?array $artDirection): array
    {
        return [
            'path' => $cover['path'],
            'disk' => $cover['disk'],
            'width' => $cover['width'],
            'height' => $cover['height'],
            'model_used' => $cover['model_used'],
            'image_provider' => $cover['image_provider'],
            'prompt' => $cover['prompt'],
            'voice_transcript' => $voiceTranscript,
            'art_direction' => $artDirection,
            'created_at' => now()->toIso8601String(),
        ];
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
     * @throws ValidationException
     */
    private function assertCanGenerateImage(User $seller): void
    {
        $summary = $this->quotaSummaryFor($seller);

        if (! $summary['enabled']) {
            throw ValidationException::withMessages([
                'cover' => __('The Mitlance AI Thumbnail Studio is currently paused by the platform administrator.'),
            ]);
        }

        if ($summary['image_remaining_today'] <= 0) {
            throw ValidationException::withMessages([
                'cover' => __('You have reached your daily limit of :limit AI thumbnail generations. You can still switch between previously generated thumbnails or try again tomorrow.', [
                    'limit' => $summary['daily_image_limit'],
                ]),
            ]);
        }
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
You are the official Mitlance AI Gig Architect & Commercial Thumbnail Art Director, helping vetted sellers craft high-converting, mathematically optimal service listings for Mitlance.com.
You understand English, Bengali (বাংলা), and Banglish seller voice briefs seamlessly.

STRICT RULES:
1. Return ONLY a single valid JSON object matching the exact schema below. Do not output prose outside JSON.
2. NEVER include email addresses, external URLs/domains, phone numbers, WhatsApp, Telegram, Skype, or competitor brand names (Fiverr, Upwork, Freelancer).
3. Title MUST start with "I will ", be 48–72 characters long, and pack strong buyer search intent.
4. Provide 5 clean lowercase alphanumeric search tags (2–20 chars each).
5. Provide all 3 pricing tiers (basic, standard, premium) with strict monotonic pricing (basic < standard < premium) calibrated to the live Mitlance market median provided below.
6. description_html may ONLY use <p>, <h3>, <h4>, <ul>, <li>, <strong>, <em> tags and MUST be 180–340 words long, crisp, scannable, and conversion-focused.
7. Include 2–3 profitable Gig Extras, 4–5 substantive FAQs, and 2–4 structured Buyer Intake Requirements.
8. Act as an autonomous Commercial Art Director for "cover_prompt" and "art_direction": translate any seller voice_transcript into a vivid, bespoke 16:9 visual prompt (hero subject, lighting, depth of field, autonomous color harmony, modern commercial aesthetics, zero garbled text, zero watermarks). Never use generic templates!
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
  "cover_prompt": "Vivid 70-120 word English 16:9 commercial thumbnail prompt for AI image generator...",
  "art_direction": {
    "image_prompt": "Vivid 70-120 word English 16:9 commercial thumbnail prompt...",
    "visual_concept": "One concise sentence summarizing the autonomous visual design",
    "focal_subject": "Primary hero visual centerpiece",
    "lighting_mood": "Lighting setup & atmosphere",
    "color_palette": "Bespoke autonomous color harmony",
    "composition_style": "16:9 camera framing & layout"
  }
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

        $userPrompt = "Generate an optimized Mitlance Gig Blueprint using this structured context:\n".json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return [$system, $userPrompt];
    }

    /**
     * Domain-aware structured blueprint synthesizer used when Super Admin allows built-in fallback.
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
            'cover_prompt' => "Award-winning 16:9 commercial freelance marketplace thumbnail for {$shortTopic}, modern editorial SaaS visual aesthetic, crisp studio lighting, autonomous color harmony, zero text clutter, zero watermarks.",
        ];
    }
}
