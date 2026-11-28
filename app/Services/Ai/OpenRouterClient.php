<?php

namespace App\Services\Ai;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenRouterClient
{
    /**
     * Send a structured JSON chat completion request via OpenRouter with automatic fallback model failover.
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
                'temperature' => $temperature ?? $settings['temperature'],
                'max_tokens' => $maxTokens ?? $settings['max_tokens'],
                'response_format' => ['type' => 'json_object'],
            ];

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
            // OpenRouter sometimes returns exact cost in USD under usage.cost; fallback estimate ~$0.60/1M blended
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
     * Request a cover image from an OpenRouter multimodal image-capable model.
     * Returns null cleanly when built_in_studio is selected or if the model does not yield image bytes.
     *
     * @return array{source: string, model: string}|null
     */
    public function generateImage(string $prompt, ?string $imageModel = null): ?array
    {
        $settings = PlatformSetting::aiAgentSettings();
        $model = $imageModel !== null && trim($imageModel) !== '' ? trim($imageModel) : $settings['image_model'];
        if ($model === 'built_in_studio' || $model === '') {
            return null;
        }

        $apiKey = PlatformSetting::decryptedOpenRouterApiKey();
        if ($apiKey === null || $apiKey === '') {
            return null;
        }

        $response = Http::withToken($apiKey)
            ->timeout(45)
            ->withHeaders($this->headers())
            ->post("{$settings['base_url']}/chat/completions", [
                'model' => $model,
                'modalities' => ['image', 'text'],
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => $prompt,
                    ],
                ],
                'image_config' => [
                    'aspect_ratio' => '16:9',
                ],
            ]);

        if ($response->failed()) {
            return null;
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();
        $message = is_array($body['choices'][0]['message'] ?? null) ? $body['choices'][0]['message'] : [];

        // OpenRouter standard image field: choices[0].message.images[0].image_url.url
        $images = is_array($message['images'] ?? null) ? $message['images'] : [];
        foreach ($images as $img) {
            if (is_array($img)) {
                $url = $img['image_url']['url'] ?? $img['url'] ?? null;
                if (is_string($url) && trim($url) !== '') {
                    return ['source' => trim($url), 'model' => (string) ($body['model'] ?? $model)];
                }
            }
        }

        // Multimodal content array fallback
        if (is_array($message['content'] ?? null)) {
            foreach ($message['content'] as $part) {
                if (is_array($part) && ($part['type'] ?? null) === 'image_url') {
                    $url = $part['image_url']['url'] ?? null;
                    if (is_string($url) && trim($url) !== '') {
                        return ['source' => trim($url), 'model' => (string) ($body['model'] ?? $model)];
                    }
                }
            }
        }

        return null;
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

        // Strip markdown ```json ... ``` wrappers if returned by a model
        $cleaned = preg_replace('/^\s*```(?:json)?\s*/i', '', $raw) ?? $raw;
        $cleaned = preg_replace('/\s*```\s*$/', '', $cleaned) ?? $cleaned;
        $cleaned = trim($cleaned);

        $decoded = json_decode($cleaned, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Fallback: extract first balanced JSON object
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
