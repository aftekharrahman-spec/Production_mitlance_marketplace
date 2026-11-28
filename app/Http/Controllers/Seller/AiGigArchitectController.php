<?php

namespace App\Http\Controllers\Seller;

use App\Enums\GigMediaType;
use App\Http\Controllers\Controller;
use App\Models\AiGigGeneration;
use App\Models\Category;
use App\Models\Gig;
use App\Models\User;
use App\Services\Ai\MitlanceAiGigArchitectService;
use App\Services\Ai\MitlanceGigScoringAlgorithm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AiGigArchitectController extends Controller
{
    public function index(
        Request $request,
        MitlanceAiGigArchitectService $architect,
        MitlanceGigScoringAlgorithm $scorer,
    ): Response {
        /** @var User $seller */
        $seller = $request->user();

        $taxonomy = Category::query()
            ->where('level', 1)
            ->where('is_active', true)
            ->with([
                'children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'),
            ])
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Category $cat) => [
                'id' => $cat->id,
                'name' => $cat->name,
                'subcategories' => $cat->children->map(fn (Category $sub) => [
                    'id' => $sub->id,
                    'name' => $sub->name,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        $generations = AiGigGeneration::query()
            ->where('user_id', $seller->id)
            ->where('status', '!=', 'failed')
            ->with(['convertedGig:id,title,status,slug', 'sourceGig:id,title,status'])
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (AiGigGeneration $gen) => $this->serializeGeneration($gen))
            ->values()
            ->all();

        $existingGigs = $seller->gigs()
            ->with(['category:id,name', 'subcategory:id,name', 'packages', 'extras', 'faqs', 'requirements', 'tags', 'media'])
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(function (Gig $gig) use ($scorer) {
                $extracted = $scorer->blueprintFromGig($gig);
                $eval = $scorer->evaluate($extracted['blueprint'], $extracted['media_meta']);
                $cover = $gig->media->firstWhere('type', GigMediaType::Image);

                return [
                    'id' => $gig->id,
                    'title' => $gig->title,
                    'status' => $gig->status->value,
                    'status_label' => $gig->status->label(),
                    'category_id' => $gig->category_id,
                    'subcategory_id' => $gig->subcategory_id,
                    'category_name' => $gig->category?->name,
                    'subcategory_name' => $gig->subcategory?->name,
                    'min_price_cents' => $gig->min_price_cents,
                    'cover_url' => $cover?->url,
                    'score_total' => $eval['total'],
                    'score_grade' => $eval['grade'],
                ];
            })
            ->values()
            ->all();

        $firstCat = $taxonomy[0] ?? null;
        $firstSub = $firstCat['subcategories'][0] ?? null;
        $initialMarket = $scorer->marketSnapshot(
            $firstCat !== null ? (int) $firstCat['id'] : null,
            $firstSub !== null ? (int) $firstSub['id'] : null,
        );

        return Inertia::render('seller/gigs/ai-studio', [
            'quota' => $architect->quotaSummaryFor($seller),
            'taxonomy' => $taxonomy,
            'initialMarket' => $initialMarket,
            'generations' => $generations,
            'existingGigs' => $existingGigs,
            'selectedGenerationId' => $request->integer('generation') ?: ($generations[0]['id'] ?? null),
        ]);
    }

    public function marketIntel(Request $request, MitlanceGigScoringAlgorithm $scorer): JsonResponse
    {
        $categoryId = $request->integer('category_id') ?: null;
        $subcategoryId = $request->integer('subcategory_id') ?: null;

        return response()->json([
            'market' => $scorer->marketSnapshot($categoryId, $subcategoryId),
        ]);
    }

    public function generate(
        Request $request,
        MitlanceAiGigArchitectService $architect,
    ): JsonResponse {
        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:categories,id'],
            'service_summary' => ['required', 'string', 'min:8', 'max:320'],
            'target_audience' => ['nullable', 'string', 'max:200'],
            'key_deliverables' => ['nullable', 'string', 'max:400'],
            'pricing_strategy' => ['nullable', 'string', Rule::in(['competitive', 'balanced', 'premium'])],
            'turnaround_speed' => ['nullable', 'string', Rule::in(['express', 'standard', 'thorough'])],
            'brand_tone' => ['nullable', 'string', Rule::in(['executive', 'friendly', 'technical'])],
            'visual_theme' => ['nullable', 'string', Rule::in(['indigo', 'emerald', 'violet', 'amber', 'slate'])],
            'voice_transcript' => ['nullable', 'string', 'max:600'],
            'voice_locale' => ['nullable', 'string', 'max:16'],
            'differentiator' => ['nullable', 'string', 'max:320'],
            'refinement_instruction' => ['nullable', 'string', 'max:400'],
            'parent_generation_id' => ['nullable', 'integer', 'exists:ai_gig_generations,id'],
            'source_gig_id' => ['nullable', 'integer', 'exists:gigs,id'],
        ]);

        /** @var User $seller */
        $seller = $request->user();

        $parent = null;
        if (! empty($data['parent_generation_id'])) {
            $parent = AiGigGeneration::query()->findOrFail((int) $data['parent_generation_id']);
            abort_unless($parent->user_id === $seller->id, 403);
        }

        $sourceGig = null;
        if (! empty($data['source_gig_id'])) {
            $sourceGig = Gig::query()->findOrFail((int) $data['source_gig_id']);
            abort_unless($sourceGig->user_id === $seller->id, 403);
        }

        $mode = $parent !== null ? 'recreate' : ($sourceGig !== null ? 'upgrade_gig' : 'create');

        $generation = $architect->generate(
            seller: $seller,
            preferences: $data,
            parent: $parent,
            sourceGig: $sourceGig,
            mode: $mode,
        );

        $generation->load(['convertedGig:id,title,status,slug', 'sourceGig:id,title,status']);

        return response()->json([
            'generation' => $this->serializeGeneration($generation),
            'quota' => $architect->quotaSummaryFor($seller),
        ], 201);
    }

    public function updateBlueprint(
        Request $request,
        AiGigGeneration $generation,
        MitlanceAiGigArchitectService $architect,
    ): JsonResponse {
        /** @var User $seller */
        $seller = $request->user();
        abort_unless($generation->user_id === $seller->id, 403);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'min:5', 'max:120'],
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'subcategory_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'tags' => ['sometimes', 'array', 'max:5'],
            'tags.*' => ['string', 'max:30'],
            'description_html' => ['sometimes', 'string', 'max:10000'],
            'packages' => ['sometimes', 'array'],
            'extras' => ['sometimes', 'array', 'max:6'],
            'faqs' => ['sometimes', 'array', 'max:6'],
            'requirements' => ['sometimes', 'array', 'max:5'],
            'cover_headline' => ['sometimes', 'string', 'max:80'],
            'cover_subheadline' => ['sometimes', 'string', 'max:100'],
            'visual_theme' => ['sometimes', 'string', Rule::in(['indigo', 'emerald', 'violet', 'amber', 'slate'])],
        ]);

        $updated = $architect->updateBlueprintInline($generation, $data);
        $updated->load(['convertedGig:id,title,status,slug', 'sourceGig:id,title,status']);

        return response()->json([
            'generation' => $this->serializeGeneration($updated),
        ]);
    }

    public function refine(
        Request $request,
        AiGigGeneration $generation,
        MitlanceAiGigArchitectService $architect,
    ): JsonResponse {
        /** @var User $seller */
        $seller = $request->user();
        abort_unless($generation->user_id === $seller->id, 403);

        $data = $request->validate([
            'focus' => ['required', 'string', Rule::in(['seo', 'pricing', 'copy', 'offer', 'trust', 'overall'])],
            'instruction' => ['required', 'string', 'min:5', 'max:400'],
        ]);

        $child = $architect->refine($seller, $generation, (string) $data['focus'], (string) $data['instruction']);
        $child->load(['convertedGig:id,title,status,slug', 'sourceGig:id,title,status']);

        return response()->json([
            'generation' => $this->serializeGeneration($child),
            'quota' => $architect->quotaSummaryFor($seller),
        ], 201);
    }

    public function regenerateCover(
        Request $request,
        AiGigGeneration $generation,
        MitlanceAiGigArchitectService $architect,
    ): JsonResponse {
        /** @var User $seller */
        $seller = $request->user();
        abort_unless($generation->user_id === $seller->id, 403);

        $data = $request->validate([
            'cover_prompt' => ['nullable', 'string', 'max:420'],
            'visual_theme' => ['nullable', 'string', Rule::in(['indigo', 'emerald', 'violet', 'amber', 'slate'])],
        ]);

        $updated = $architect->regenerateCover(
            generation: $generation,
            customPrompt: isset($data['cover_prompt']) ? (string) $data['cover_prompt'] : null,
            visualTheme: isset($data['visual_theme']) ? (string) $data['visual_theme'] : null,
        );
        $updated->load(['convertedGig:id,title,status,slug', 'sourceGig:id,title,status']);

        return response()->json([
            'generation' => $this->serializeGeneration($updated),
            'quota' => $architect->quotaSummaryFor($seller),
        ]);
    }

    /**
     * 2-Stage Voice-to-AI-Thumbnail endpoint:
     * Processes seller Bengali/English voice input -> Autonomous AI Art Director -> OpenRouter AI Image Model.
     */
    public function voiceThumbnail(
        Request $request,
        AiGigGeneration $generation,
        MitlanceAiGigArchitectService $architect,
    ): JsonResponse {
        /** @var User $seller */
        $seller = $request->user();
        abort_unless($generation->user_id === $seller->id, 403);

        $data = $request->validate([
            'voice_transcript' => ['required', 'string', 'min:4', 'max:600'],
            'voice_locale' => ['nullable', 'string', 'max:16'],
            'preferred_title' => ['nullable', 'string', 'max:120'],
            'category_hint' => ['nullable', 'string', 'max:80'],
            'apply_suggested_title' => ['sometimes', 'boolean'],
        ]);

        $updated = $architect->generateVoiceThumbnail(
            seller: $seller,
            generation: $generation,
            voiceTranscript: (string) $data['voice_transcript'],
            voiceLocale: isset($data['voice_locale']) ? (string) $data['voice_locale'] : null,
            preferredTitle: isset($data['preferred_title']) ? (string) $data['preferred_title'] : null,
            categoryHint: isset($data['category_hint']) ? (string) $data['category_hint'] : null,
            applySuggestedTitle: (bool) ($data['apply_suggested_title'] ?? false),
        );
        $updated->load(['convertedGig:id,title,status,slug', 'sourceGig:id,title,status']);

        return response()->json([
            'generation' => $this->serializeGeneration($updated),
            'quota' => $architect->quotaSummaryFor($seller),
        ]);
    }

    /**
     * One-click switcher between previously generated AI thumbnails saved in cover_history.
     */
    public function selectCover(
        Request $request,
        AiGigGeneration $generation,
        MitlanceAiGigArchitectService $architect,
    ): JsonResponse {
        /** @var User $seller */
        $seller = $request->user();
        abort_unless($generation->user_id === $seller->id, 403);

        $data = $request->validate([
            'cover_path' => ['required', 'string', 'max:255'],
        ]);

        $updated = $architect->selectCoverFromHistory($generation, (string) $data['cover_path']);
        $updated->load(['convertedGig:id,title,status,slug', 'sourceGig:id,title,status']);

        return response()->json([
            'generation' => $this->serializeGeneration($updated),
        ]);
    }

    /**
     * Side-by-side mathematical comparison between any 2 AI Generations OR an existing seller Gig vs an AI Generation.
     * Query format: ?left=gen:12&right=gen:15  OR  ?left=gig:4&right=gen:15
     */
    public function compare(Request $request, MitlanceGigScoringAlgorithm $scorer): JsonResponse
    {
        $data = $request->validate([
            'left' => ['required', 'string', 'regex:/^(gen|gig):\d+$/'],
            'right' => ['required', 'string', 'regex:/^(gen|gig):\d+$/'],
        ]);

        /** @var User $seller */
        $seller = $request->user();

        $leftItem = $this->resolveComparisonTarget($seller, (string) $data['left'], $scorer);
        $rightItem = $this->resolveComparisonTarget($seller, (string) $data['right'], $scorer);

        $comparison = $scorer->compare($leftItem['score_breakdown'], $rightItem['score_breakdown']);

        return response()->json([
            'left' => $leftItem,
            'right' => $rightItem,
            'comparison' => $comparison,
        ]);
    }

    public function convertToDraft(
        Request $request,
        AiGigGeneration $generation,
        MitlanceAiGigArchitectService $architect,
    ): JsonResponse {
        /** @var User $seller */
        $seller = $request->user();
        abort_unless($generation->user_id === $seller->id, 403);

        $gig = $architect->convertToDraftGig($seller, $generation);
        $generation->refresh()->load(['convertedGig:id,title,status,slug', 'sourceGig:id,title,status']);

        return response()->json([
            'gig_id' => $gig->id,
            'status' => $gig->status->value,
            'edit_url' => route('seller.gigs.edit', ['gig' => $gig->id, 'step' => 1]),
            'generation' => $this->serializeGeneration($generation),
        ], 201);
    }

    public function destroy(Request $request, AiGigGeneration $generation): JsonResponse
    {
        /** @var User $seller */
        $seller = $request->user();
        abort_unless($generation->user_id === $seller->id, 403);

        // Clean up active cover AND all historical thumbnail variants so zero orphaned files stay on disk
        $pathsToDelete = [];
        if ($generation->cover_image_path !== null) {
            $pathsToDelete[$generation->cover_image_path] = $generation->cover_image_disk;
        }
        foreach (is_array($generation->cover_history) ? $generation->cover_history : [] as $entry) {
            $p = is_string($entry['path'] ?? null) ? $entry['path'] : '';
            $d = is_string($entry['disk'] ?? null) && $entry['disk'] !== '' ? $entry['disk'] : $generation->cover_image_disk;
            if ($p !== '') {
                $pathsToDelete[$p] = $d;
            }
        }
        foreach ($pathsToDelete as $path => $disk) {
            Storage::disk($disk)->delete($path);
        }

        $generation->delete();

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveComparisonTarget(User $seller, string $spec, MitlanceGigScoringAlgorithm $scorer): array
    {
        [$kind, $rawId] = explode(':', $spec, 2);
        $id = (int) $rawId;

        if ($kind === 'gen') {
            $gen = AiGigGeneration::query()->findOrFail($id);
            abort_unless($gen->user_id === $seller->id, 403);

            $blueprint = is_array($gen->blueprint) ? $gen->blueprint : [];
            $breakdown = is_array($gen->score_breakdown)
                ? $gen->score_breakdown
                : $scorer->evaluate($blueprint, [
                    'has_image' => $gen->cover_image_path !== null,
                    'width' => $gen->cover_image_width,
                    'height' => $gen->cover_image_height,
                    'prompt' => $gen->cover_prompt,
                    'image_provider' => $gen->image_provider,
                ]);

            return [
                'ref' => "gen:{$gen->id}",
                'kind' => 'generation',
                'id' => $gen->id,
                'label' => "AI Draft v{$gen->version_number} (#{$gen->id})",
                'mode' => $gen->mode,
                'model_used' => $gen->model_used,
                'cover_image_url' => $gen->cover_image_url,
                'blueprint' => $blueprint,
                'score_total' => (float) ($breakdown['total'] ?? $gen->score_total),
                'score_grade' => (string) ($breakdown['grade'] ?? $gen->score_grade),
                'score_breakdown' => $breakdown,
                'created_at' => $gen->created_at?->toIso8601String(),
            ];
        }

        $gig = Gig::query()
            ->with(['category:id,name', 'subcategory:id,name', 'packages', 'extras', 'faqs', 'requirements', 'tags', 'media'])
            ->findOrFail($id);
        abort_unless($gig->user_id === $seller->id, 403);

        $extracted = $scorer->blueprintFromGig($gig);
        $breakdown = $scorer->evaluate($extracted['blueprint'], $extracted['media_meta']);
        $cover = $gig->media->firstWhere('type', GigMediaType::Image);

        return [
            'ref' => "gig:{$gig->id}",
            'kind' => 'gig',
            'id' => $gig->id,
            'label' => "Existing Gig (#{$gig->id} · {$gig->status->label()})",
            'mode' => 'existing_gig',
            'model_used' => 'Manual / Existing',
            'cover_image_url' => $cover?->url,
            'blueprint' => [
                ...$extracted['blueprint'],
                'category_name' => $gig->category !== null ? $gig->category->name : 'Category',
                'subcategory_name' => $gig->subcategory !== null ? $gig->subcategory->name : 'Subcategory',
            ],
            'score_total' => $breakdown['total'],
            'score_grade' => $breakdown['grade'],
            'score_breakdown' => $breakdown,
            'created_at' => $gig->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeGeneration(AiGigGeneration $gen): array
    {
        return [
            'id' => $gen->id,
            'parent_generation_id' => $gen->parent_generation_id,
            'source_gig_id' => $gen->source_gig_id,
            'converted_gig_id' => $gen->converted_gig_id,
            'converted_gig' => $gen->convertedGig ? [
                'id' => $gen->convertedGig->id,
                'title' => $gen->convertedGig->title,
                'status' => $gen->convertedGig->status->value,
                'edit_url' => route('seller.gigs.edit', ['gig' => $gen->convertedGig->id, 'step' => 1]),
            ] : null,
            'version_number' => $gen->version_number,
            'status' => $gen->status,
            'mode' => $gen->mode,
            'provider' => $gen->provider,
            'model_used' => $gen->model_used,
            'image_model_used' => $gen->image_model_used,
            'image_provider' => $gen->image_provider,
            'preferences' => $gen->preferences ?? [],
            'voice_transcript' => $gen->voice_transcript,
            'voice_locale' => $gen->voice_locale,
            'blueprint' => $gen->blueprint ?? [],
            'cover_image_url' => $gen->cover_image_url,
            'cover_image_width' => $gen->cover_image_width,
            'cover_image_height' => $gen->cover_image_height,
            'cover_prompt' => $gen->cover_prompt,
            'art_direction' => $gen->art_direction,
            'cover_history' => $gen->coverHistoryWithUrls(),
            'image_error' => $gen->image_error,
            'score_total' => (float) $gen->score_total,
            'score_grade' => $gen->score_grade,
            'score_breakdown' => $gen->score_breakdown ?? [],
            'prompt_tokens' => $gen->prompt_tokens,
            'completion_tokens' => $gen->completion_tokens,
            'latency_ms' => $gen->latency_ms,
            'created_at' => $gen->created_at?->toIso8601String(),
        ];
    }
}
