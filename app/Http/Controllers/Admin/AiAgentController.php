<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\AiGigGeneration;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Ai\GigCoverImageGenerator;
use App\Services\Ai\OpenRouterClient;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AiAgentController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $totalGenerations = AiGigGeneration::query()->count();
        $todayGenerations = AiGigGeneration::query()->where('created_at', '>=', now()->startOfDay())->count();
        $convertedCount = AiGigGeneration::query()->whereNotNull('converted_gig_id')->count();
        $failedCount = AiGigGeneration::query()->where('status', 'failed')->count();
        $aiImageCount = AiGigGeneration::query()->where('image_provider', 'openrouter_ai')->count();
        $studioFallbackCount = AiGigGeneration::query()->where('image_provider', 'studio_fallback')->count();
        $avgScore = round((float) AiGigGeneration::query()->where('status', '!=', 'failed')->avg('score_total'), 2);
        $totalTokens = (int) AiGigGeneration::query()->selectRaw('COALESCE(SUM(prompt_tokens + completion_tokens), 0) as t')->value('t');
        $totalCostMicros = (int) AiGigGeneration::query()->sum('estimated_cost_micros');

        $recentGenerations = AiGigGeneration::query()
            ->with(['user:id,name,username,email', 'convertedGig:id,title,status'])
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (AiGigGeneration $g) => [
                'id' => $g->id,
                'seller_name' => $g->user->name,
                'seller_username' => $g->user->username,
                'seller_email' => $g->user->email,
                'version_number' => $g->version_number,
                'status' => $g->status,
                'mode' => $g->mode,
                'provider' => $g->provider,
                'model_used' => $g->model_used,
                'image_model_used' => $g->image_model_used,
                'image_provider' => $g->image_provider,
                'has_voice_brief' => $g->voice_transcript !== null && $g->voice_transcript !== '',
                'title' => is_array($g->blueprint) ? (string) ($g->blueprint['title'] ?? 'Untitled Draft') : 'Failed Run',
                'score_total' => (float) $g->score_total,
                'score_grade' => $g->score_grade,
                'tokens' => $g->prompt_tokens + $g->completion_tokens,
                'estimated_cost_usd' => round($g->estimated_cost_micros / 1_000_000, 5),
                'latency_ms' => $g->latency_ms,
                'converted_gig_id' => $g->converted_gig_id,
                'error_message' => $g->error_message,
                'image_error' => $g->image_error,
                'created_at' => $g->created_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('admin/ai-agent/index', [
            'aiSettings' => PlatformSetting::safeAiAgentSettings(),
            'stats' => [
                'total_generations' => $totalGenerations,
                'today_generations' => $todayGenerations,
                'converted_count' => $convertedCount,
                'failed_count' => $failedCount,
                'ai_image_count' => $aiImageCount,
                'studio_fallback_count' => $studioFallbackCount,
                'avg_score' => $avgScore,
                'total_tokens' => $totalTokens,
                'total_cost_usd' => round($totalCostMicros / 1_000_000, 4),
            ],
            'recentGenerations' => $recentGenerations,
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $existing = PlatformSetting::aiAgentSettings();

        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'clear_api_key' => ['sometimes', 'boolean'],
            'base_url' => ['required', 'url', 'max:255'],
            'primary_model' => ['required', 'string', 'min:3', 'max:120'],
            'fallback_model' => ['nullable', 'string', 'max:120'],
            'image_model' => ['required', 'string', 'min:3', 'max:120'],
            'fallback_image_model' => ['nullable', 'string', 'max:120'],
            'allow_builtin_fallback' => ['required', 'boolean'],
            'daily_limit_per_seller' => ['required', 'integer', 'min:1', 'max:200'],
            'daily_image_limit_per_seller' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'max_tokens' => ['required', 'integer', 'min:800', 'max:8000'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:1.2'],
            'system_guardrails' => ['nullable', 'string', 'max:1000'],
        ]);

        // Security invariant: base_url MUST be HTTPS
        if (! str_starts_with(strtolower(trim((string) $data['base_url'])), 'https://')) {
            throw ValidationException::withMessages([
                'base_url' => __('OpenRouter Base URL must use HTTPS.'),
            ]);
        }

        $plainKey = is_string($data['api_key'] ?? null) ? trim($data['api_key']) : '';
        $clearKey = (bool) ($data['clear_api_key'] ?? false);

        if ($plainKey !== '' && ! str_starts_with($plainKey, 'sk-or-')) {
            throw ValidationException::withMessages([
                'api_key' => __('OpenRouter API key must begin with sk-or-.'),
            ]);
        }

        $encryptedKey = $existing['api_key_encrypted'];
        if ($clearKey) {
            $encryptedKey = null;
        } elseif ($plainKey !== '') {
            $encryptedKey = Crypt::encryptString($plainKey);
        }

        $newImageModel = trim((string) $data['image_model']);
        $newFallbackImageModel = array_key_exists('fallback_image_model', $data)
            ? trim((string) ($data['fallback_image_model'] ?? ''))
            : $existing['fallback_image_model'];
        $imageModelChanged = $newImageModel !== $existing['image_model'] || $plainKey !== '' || $clearKey;

        PlatformSetting::setValue('ai_agent_settings', [
            'enabled' => (bool) $data['enabled'],
            'api_key_encrypted' => $encryptedKey,
            'base_url' => rtrim(trim((string) $data['base_url']), '/'),
            'primary_model' => trim((string) $data['primary_model']),
            'fallback_model' => trim((string) ($data['fallback_model'] ?? '')),
            'image_model' => $newImageModel,
            'fallback_image_model' => $newFallbackImageModel,
            'allow_builtin_fallback' => (bool) $data['allow_builtin_fallback'],
            'daily_limit_per_seller' => (int) $data['daily_limit_per_seller'],
            'daily_image_limit_per_seller' => (int) ($data['daily_image_limit_per_seller'] ?? $existing['daily_image_limit_per_seller']),
            'max_tokens' => (int) $data['max_tokens'],
            'autonomous_sampling' => true,
            'system_guardrails' => trim((string) ($data['system_guardrails'] ?? '')),
            'last_verified_at' => $plainKey !== '' || $clearKey ? null : $existing['last_verified_at'],
            'last_verified_label' => $plainKey !== '' || $clearKey ? null : $existing['last_verified_label'],
            'last_image_verified_at' => $imageModelChanged ? null : $existing['last_image_verified_at'],
            'last_image_verified_model' => $imageModelChanged ? null : $existing['last_image_verified_model'],
        ]);

        // Strictly redacted audit metadata — NEVER log plaintext OpenRouter API key
        $audit->log(
            action: 'ai_agent.settings_updated',
            summary: 'Super Admin updated Mitlance OpenRouter AI Agent settings (Text: '.trim((string) $data['primary_model']).' | Image: '.$newImageModel.')',
            actor: $actor,
            metadata: [
                'enabled' => (bool) $data['enabled'],
                'primary_model' => trim((string) $data['primary_model']),
                'fallback_model' => trim((string) ($data['fallback_model'] ?? '')),
                'image_model' => $newImageModel,
                'fallback_image_model' => $newFallbackImageModel,
                'allow_builtin_fallback' => (bool) $data['allow_builtin_fallback'],
                'daily_limit_per_seller' => (int) $data['daily_limit_per_seller'],
                'daily_image_limit_per_seller' => (int) ($data['daily_image_limit_per_seller'] ?? $existing['daily_image_limit_per_seller']),
                'autonomous_sampling' => true,
                'api_key_updated' => $plainKey !== '',
                'api_key_cleared' => $clearKey,
            ],
        );

        return back()->with('success', __('OpenRouter AI Agent & Image Engine settings encrypted and saved cleanly.'));
    }

    public function testConnection(
        Request $request,
        OpenRouterClient $openRouter,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        try {
            $info = $openRouter->testConnection();
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $current = PlatformSetting::aiAgentSettings();
        $verifiedAt = CarbonImmutable::now()->toIso8601String();
        PlatformSetting::setValue('ai_agent_settings', [
            ...$current,
            'last_verified_at' => $verifiedAt,
            'last_verified_label' => $info['label'],
        ]);

        $audit->log(
            action: 'ai_agent.connection_verified',
            summary: "Verified OpenRouter API key [{$info['label']}] ({$info['latency_ms']}ms)",
            actor: $actor,
            metadata: [
                'label' => $info['label'],
                'usage_usd' => $info['usage_usd'],
                'limit_usd' => $info['limit_usd'],
                'latency_ms' => $info['latency_ms'],
            ],
        );

        return response()->json([
            'ok' => true,
            'verified_at' => $verifiedAt,
            'account' => $info,
        ]);
    }

    /**
     * Live 1-click verification probe for Super Admin's selected OpenRouter AI Image Model.
     */
    public function testImageModel(
        Request $request,
        OpenRouterClient $openRouter,
        GigCoverImageGenerator $coverGenerator,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $data = $request->validate([
            'image_model' => ['nullable', 'string', 'max:120'],
        ]);

        $requestedModel = is_string($data['image_model'] ?? null) && trim($data['image_model']) !== ''
            ? trim($data['image_model'])
            : null;

        try {
            $result = $openRouter->testImageModel($requestedModel);
            $previewUri = $coverGenerator->verifyAndBuildPreviewDataUri($result['source']);
            if ($previewUri === null) {
                return response()->json([
                    'ok' => false,
                    'message' => __('OpenRouter responded, but the returned image failed SSRF or raster validation.'),
                ], 422);
            }
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $current = PlatformSetting::aiAgentSettings();
        $verifiedAt = CarbonImmutable::now()->toIso8601String();
        PlatformSetting::setValue('ai_agent_settings', [
            ...$current,
            'last_image_verified_at' => $verifiedAt,
            'last_image_verified_model' => $result['model'],
        ]);

        $audit->log(
            action: 'ai_agent.image_model_verified',
            summary: "Verified OpenRouter AI Image Model [{$result['model']}] ({$result['latency_ms']}ms)",
            actor: $actor,
            metadata: [
                'model' => $result['model'],
                'latency_ms' => $result['latency_ms'],
                'estimated_cost_usd' => $result['estimated_cost_usd'],
            ],
        );

        return response()->json([
            'ok' => true,
            'verified_at' => $verifiedAt,
            'image' => [
                'model' => $result['model'],
                'latency_ms' => $result['latency_ms'],
                'estimated_cost_usd' => $result['estimated_cost_usd'],
                'preview_data_uri' => $previewUri,
            ],
        ]);
    }
}
