<?php

namespace App\Services\Ai;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenRouterClient
{
    /**
     * Send a structured JSON chat completion request via OpenRouter with automatic fallback model failover.
     * Uses autonomous model sampling by default (no rigid hardcoded temperature).
     *
     * @return array{
     *     data: array<string, mixed>,
     *     model: string,
     *     prompt_tokens: int,
     *     completion_tokens: int,
     *     estimated_cost_micros: int,
     *     latency_ms: int
     * }
     */
    public function chatJson(
        string $systemPrompt,
        string $userPrompt,
        ?string $model = null,
        ?int $maxTokens = null,
        ?float $temperature = null,
    ): array {
        $settings = PlatformSetting::aiAgentSettings();
        $apiKey = PlatformSetting::decryptedOpenRouterApiKey();

        if ($apiKey === null || $apiKey === '') {
            throw new RuntimeException('OpenRouter API key is not configured.');
        }

        $baseUrl = $settings['base_url'];
        $primary = $model !== null && trim($model) !== '' ? trim($model) : $settings['primary_model'];
        $fallback = $settings['fallback_model'];
        $modelsToTry = array_values(array_unique(array_filter([$primary, $fallback])));

        $lastError = 'OpenRouter did not return a response.';
        $startedAt = microtime(true);

        foreach ($modelsToTry as $candidateModel) {
            $payload = [
                'model' => $candidateModel,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
                'max_tokens' => $maxTokens ?? $settings['max_tokens'],
                'response_format' => ['type' => 'json_object'],
            ];

            // Autonomous AI sampling: only attach temperature if an explicit caller override was passed
            if ($temperature !== null) {
                $payload['temperature'] = $temperature;
            }

            $response = Http::withToken($apiKey)
                ->timeout(45)
                ->withHeaders($this->headers())
                ->post("{$baseUrl}/chat/completions", $payload);

            if ($response->failed()) {
                $msg = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());
                $lastError = "Model [{$candidateModel}] failed: {$msg}";

                continue;
            }

            /** @var array<string, mixed> $body */
            $body = $response->json();
            $content = $this->extractMessageText($body);
            $decoded = $this->decodeJsonContent($content);

            if ($decoded === null) {
                $lastError = "Model [{$candidateModel}] returned non-JSON output.";

                continue;
            }

            $usage = is_array($body['usage'] ?? null) ? $body['usage'] : [];
            $promptTokens = max(0, (int) ($usage['prompt_tokens'] ?? 0));
            $completionTokens = max(0, (int) ($usage['completion_tokens'] ?? 0));
            $exactCostUsd = is_numeric($usage['cost'] ?? null) ? (float) $usage['cost'] : null;
            $estimatedCostMicros = $exactCostUsd !== null
                ? max(0, (int) round($exactCostUsd * 1_000_000))
                : (int) round((($promptTokens * 0.25) + ($completionTokens * 1.0)) / 1000);

            return [
                'data' => $decoded,
                'model' => (string) ($body['model'] ?? $candidateModel),
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'estimated_cost_micros' => $estimatedCostMicros,
                'latency_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
            ];
        }

        throw new RuntimeException($lastError);
    }

    /**
     * Request a real AI cover thumbnail from OpenRouter with:
     *  - Smart dual-modality detection (['image'] for FLUX/diffusion vs ['image', 'text'] for Gemini/GPT-Image)
     *  - Automatic alternate-modality retry on HTTP 400/422 modality mismatch
     *  - Automatic failover from primary image model to fallback image model
     *
     * Returns null ONLY when Super Admin explicitly chose 'built_in_studio'.
     * Throws RuntimeException with clear diagnostics when an AI image model is configured but fails.
     *
     * @return array{source: string, model: string, estimated_cost_micros: int, latency_ms: int}|null
     */
    public function generateImage(
        string $prompt,
        ?string $imageModel = null,
        ?string $fallbackImageModel = null,
        bool $useFallback = true,
    ): ?array {
        $settings = PlatformSetting::aiAgentSettings();
        $primary = $imageModel !== null && trim($imageModel) !== '' ? trim($imageModel) : $settings['image_model'];
        if ($primary === 'built_in_studio' || $primary === '') {
            return null;
        }

        $apiKey = PlatformSetting::decryptedOpenRouterApiKey();
        if ($apiKey === null || $apiKey === '') {
            throw new RuntimeException('OpenRouter API key is not configured for AI thumbnail generation.');
        }

        $fallback = $useFallback
            ? trim((string) ($fallbackImageModel ?? $settings['fallback_image_model']))
            : '';

        $modelsToTry = array_values(array_unique(array_filter(
            array_map($this->normalizeImageModelSlug(...), [$primary, $fallback]),
            fn (string $m): bool => $m !== '' && $m !== 'built_in_studio',
        )));

        $startedAt = microtime(true);
        $lastError = 'OpenRouter image model did not return image data.';

        foreach ($modelsToTry as $candidateModel) {
            $modalityStrategies = $this->modalityStrategiesFor($candidateModel);

            foreach ($modalityStrategies as $modalities) {
                $payload = [
                    'model' => $candidateModel,
                    'modalities' => $modalities,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => $prompt,
                        ],
                    ],
                    'image_config' => [
                        'aspect_ratio' => '16:9',
                    ],
                ];

                $response = Http::withToken($apiKey)
                    ->timeout(60)
                    ->withHeaders($this->headers())
                    ->post("{$settings['base_url']}/chat/completions", $payload);

                if ($response->failed()) {
                    $status = $response->status();
                    $msg = (string) ($response->json('error.message') ?? 'HTTP '.$status);
                    $lastError = "Image model [{$candidateModel}] failed ({$status}): {$msg}";

                    // Retry with alternate modalities only on client schema/modality errors (400/422)
                    if (in_array($status, [400, 422], true)) {
                        continue;
                    }

                    // For auth/quota/rate-limit/5xx, skip directly to next fallback model
                    break;
                }

                /** @var array<string, mixed> $body */
                $body = $response->json() ?? [];
                $source = $this->extractImageSource($body);

                if ($source !== null) {
                    $usage = is_array($body['usage'] ?? null) ? $body['usage'] : [];
                    $exactCostUsd = is_numeric($usage['cost'] ?? null) ? (float) $usage['cost'] : null;
                    $resolvedModel = (string) ($body['model'] ?? $candidateModel);
                    $costMicros = $exactCostUsd !== null
                        ? max(0, (int) round($exactCostUsd * 1_000_000))
                        : $this->defaultImageCostMicros($resolvedModel);

                    return [
                        'source' => $source,
                        'model' => $resolvedModel,
                        'estimated_cost_micros' => $costMicros,
                        'latency_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
                    ];
                }

                $lastError = "Image model [{$candidateModel}] responded without an image attachment.";
            }
        }

        throw new RuntimeException($lastError);
    }

    /**
     * Run a live verification probe against Super Admin's selected OpenRouter AI image model.
     *
     * @return array{source: string, model: string, estimated_cost_usd: float, latency_ms: int}
     */
    public function testImageModel(?string $imageModel = null): array
    {
        $settings = PlatformSetting::aiAgentSettings();
        $target = $imageModel !== null && trim($imageModel) !== '' ? trim($imageModel) : $settings['image_model'];
        if ($target === '' || $target === 'built_in_studio') {
            throw new RuntimeException('Select a real OpenRouter AI image model (e.g. black-forest-labs/flux.2-klein-4b) before testing.');
        }

        $probePrompt = 'Clean minimalist 16:9 commercial studio banner for a modern global technology service, sleek glass geometric lighting accents on dark obsidian backdrop, soft studio rim light, photorealistic editorial quality, zero text, zero watermark.';
        $result = $this->generateImage($probePrompt, $target, '', false);
        if ($result === null) {
            throw new RuntimeException("Model [{$target}] returned empty image output.");
        }

        return [
            'source' => $result['source'],
            'model' => $result['model'],
            'estimated_cost_usd' => round($result['estimated_cost_micros'] / 1_000_000, 5),
            'latency_ms' => $result['latency_ms'],
        ];
    }

    /**
     * Live health & credit inspection against OpenRouter GET /auth/key.
     *
     * @return array{
     *     label: string,
     *     usage_usd: float,
     *     limit_usd: float|null,
     *     remaining_usd: float|null,
     *     is_free_tier: bool,
     *     latency_ms: int
     * }
     */
    public function testConnection(?string $overrideKey = null): array
    {
        $settings = PlatformSetting::aiAgentSettings();
        $apiKey = $overrideKey !== null && trim($overrideKey) !== ''
            ? trim($overrideKey)
            : PlatformSetting::decryptedOpenRouterApiKey();

        if ($apiKey === null || $apiKey === '') {
            throw new RuntimeException('OpenRouter API key is not saved yet.');
        }

        $started = microtime(true);
        $response = Http::withToken($apiKey)
            ->timeout(15)
            ->withHeaders($this->headers())
            ->get("{$settings['base_url']}/auth/key");

        if ($response->failed()) {
            $msg = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());
            throw new RuntimeException('OpenRouter authentication failed: '.$msg);
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();
        $data = is_array($body['data'] ?? null) ? $body['data'] : $body;

        $usage = is_numeric($data['usage'] ?? null) ? round((float) $data['usage'], 4) : 0.0;
        $limit = is_numeric($data['limit'] ?? null) ? round((float) $data['limit'], 4) : null;
        $remaining = is_numeric($data['limit_remaining'] ?? null)
            ? round((float) $data['limit_remaining'], 4)
            : ($limit !== null ? max(0.0, round($limit - $usage, 4)) : null);

        return [
            'label' => (string) ($data['label'] ?? 'OpenRouter Key'),
            'usage_usd' => $usage,
            'limit_usd' => $limit,
            'remaining_usd' => $remaining,
            'is_free_tier' => (bool) ($data['is_free_tier'] ?? false),
            'latency_ms' => max(1, (int) round((microtime(true) - $started) * 1000)),
        ];
    }

    /**
     * Automatically map deprecated OpenRouter preview image slugs to their live GA equivalents.
     */
    private function normalizeImageModelSlug(string $model): string
    {
        $trimmed = trim($model);

        return match ($trimmed) {
            'google/gemini-2.5-flash-image-preview' => 'google/gemini-2.5-flash-image',
            default => $trimmed,
        };
    }

    /**
     * Pure image families on OpenRouter expect ['image'] first; multimodal LLMs expect ['image', 'text'] first.
     *
     * @return list<list<string>>
     */
    private function modalityStrategiesFor(string $model): array
    {
        $lower = strtolower($model);
        $pureImageHints = ['flux', 'gpt-image-', 'riverflow', 'seedream', 'recraft', 'stable-diffusion', 'sdxl', 'ideogram', 'imagen', 'playground'];

        foreach ($pureImageHints as $hint) {
            if (str_contains($lower, $hint)) {
                return [['image'], ['image', 'text']];
            }
        }

        return [['image', 'text'], ['image']];
    }

    /**
     * Extract an image URL or base64 data URI from any OpenRouter / OpenAI-compatible image response shape.
     *
     * @param  array<string, mixed>  $body
     */
    private function extractImageSource(array $body): ?string
    {
        $message = is_array($body['choices'][0]['message'] ?? null) ? $body['choices'][0]['message'] : [];

        // 1. OpenRouter canonical field: choices[0].message.images[i]
        $images = is_array($message['images'] ?? null) ? $message['images'] : [];
        foreach ($images as $img) {
            if (is_string($img) && trim($img) !== '') {
                return trim($img);
            }
            if (is_array($img)) {
                $url = $img['image_url']['url'] ?? $img['url'] ?? null;
                if (is_string($url) && trim($url) !== '') {
                    return trim($url);
                }
                $b64 = $img['b64_json'] ?? null;
                if (is_string($b64) && trim($b64) !== '') {
                    return 'data:image/png;base64,'.trim($b64);
                }
            }
        }

        // 2. Multimodal content blocks: choices[0].message.content[i]
        $content = $message['content'] ?? null;
        if (is_array($content)) {
            foreach ($content as $part) {
                if (! is_array($part)) {
                    continue;
                }
                if (($part['type'] ?? null) === 'image_url') {
                    $url = $part['image_url']['url'] ?? null;
                    if (is_string($url) && trim($url) !== '') {
                        return trim($url);
                    }
                }
                if (is_string($part['b64_json'] ?? null) && trim($part['b64_json']) !== '') {
                    return 'data:image/png;base64,'.trim($part['b64_json']);
                }
            }
        } elseif (is_string($content) && preg_match('#(data:image/(?:png|jpeg|jpg|webp);base64,[A-Za-z0-9+/=]+)#i', $content, $m)) {
            return $m[1];
        }

        // 3. Dedicated OpenAI /images shape fallback: data[0].url or data[0].b64_json
        $dataItems = is_array($body['data'] ?? null) ? $body['data'] : [];
        foreach ($dataItems as $item) {
            if (! is_array($item)) {
                continue;
            }
            if (is_string($item['url'] ?? null) && trim($item['url']) !== '') {
                return trim($item['url']);
            }
            if (is_string($item['b64_json'] ?? null) && trim($item['b64_json']) !== '') {
                return 'data:image/png;base64,'.trim($item['b64_json']);
            }
        }

        return null;
    }

    private function defaultImageCostMicros(string $model): int
    {
        $lower = strtolower($model);

        return match (true) {
            str_contains($lower, 'gpt-image-2') => 10_000,
            str_contains($lower, 'flux.2-klein') => 14_000,
            str_contains($lower, 'gpt-5-image-mini') => 18_000,
            str_contains($lower, 'gemini-2.5-flash-image') => 39_000,
            str_contains($lower, 'flux.2-flex') => 40_000,
            str_contains($lower, 'flux.2-pro') => 55_000,
            default => 20_000,
        };
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'HTTP-Referer' => (string) config('app.url', 'https://mitlance.com'),
            'X-Title' => 'Mitlance AI Gig Architect',
            'Accept' => 'application/json',
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function extractMessageText(array $body): string
    {
        $content = $body['choices'][0]['message']['content'] ?? '';
        if (is_string($content)) {
            return trim($content);
        }

        if (is_array($content)) {
            $parts = [];
            foreach ($content as $chunk) {
                if (is_array($chunk) && is_string($chunk['text'] ?? null)) {
                    $parts[] = $chunk['text'];
                }
            }

            return trim(implode("\n", $parts));
        }

        return '';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonContent(string $raw): ?array
    {
        if ($raw === '') {
            return null;
        }

        $cleaned = preg_replace('/^\s*```(?:json)?\s*/i', '', $raw) ?? $raw;
        $cleaned = preg_replace('/\s*```\s*$/', '', $cleaned) ?? $cleaned;
        $cleaned = trim($cleaned);

        $decoded = json_decode($cleaned, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $start = strpos($cleaned, '{');
        $end = strrpos($cleaned, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $slice = substr($cleaned, $start, $end - $start + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }
}
