<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $parent_generation_id
 * @property int|null $source_gig_id
 * @property int|null $converted_gig_id
 * @property int $version_number
 * @property string $status
 * @property string $mode
 * @property string $provider
 * @property string $model_used
 * @property string|null $image_model_used
 * @property string $image_provider
 * @property array<string, mixed>|null $preferences
 * @property string|null $voice_transcript
 * @property string|null $voice_locale
 * @property array<string, mixed>|null $blueprint
 * @property string|null $cover_image_path
 * @property string $cover_image_disk
 * @property int|null $cover_image_width
 * @property int|null $cover_image_height
 * @property string|null $cover_prompt
 * @property array<string, mixed>|null $art_direction
 * @property list<array<string, mixed>>|null $cover_history
 * @property float $score_total
 * @property string $score_grade
 * @property array<string, mixed>|null $score_breakdown
 * @property int $prompt_tokens
 * @property int $completion_tokens
 * @property int $estimated_cost_micros
 * @property int $latency_ms
 * @property string|null $error_message
 * @property string|null $image_error
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read string|null $cover_image_url
 */
class AiGigGeneration extends Model
{
    protected $fillable = [
        'user_id',
        'parent_generation_id',
        'source_gig_id',
        'converted_gig_id',
        'version_number',
        'status',
        'mode',
        'provider',
        'model_used',
        'image_model_used',
        'image_provider',
        'preferences',
        'voice_transcript',
        'voice_locale',
        'blueprint',
        'cover_image_path',
        'cover_image_disk',
        'cover_image_width',
        'cover_image_height',
        'cover_prompt',
        'art_direction',
        'cover_history',
        'score_total',
        'score_grade',
        'score_breakdown',
        'prompt_tokens',
        'completion_tokens',
        'estimated_cost_micros',
        'latency_ms',
        'error_message',
        'image_error',
    ];

    protected $attributes = [
        'version_number' => 1,
        'status' => 'completed',
        'mode' => 'create',
        'provider' => 'openrouter',
        'image_provider' => 'openrouter_ai',
        'cover_image_disk' => 'public',
        'score_total' => 0.0,
        'score_grade' => 'C',
        'prompt_tokens' => 0,
        'completion_tokens' => 0,
        'estimated_cost_micros' => 0,
        'latency_ms' => 0,
    ];

    protected $appends = ['cover_image_url'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'preferences' => 'array',
            'blueprint' => 'array',
            'art_direction' => 'array',
            'cover_history' => 'array',
            'cover_image_width' => 'integer',
            'cover_image_height' => 'integer',
            'score_total' => 'float',
            'score_breakdown' => 'array',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'estimated_cost_micros' => 'integer',
            'latency_ms' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_generation_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_generation_id');
    }

    /**
     * @return BelongsTo<Gig, $this>
     */
    public function sourceGig(): BelongsTo
    {
        return $this->belongsTo(Gig::class, 'source_gig_id');
    }

    /**
     * @return BelongsTo<Gig, $this>
     */
    public function convertedGig(): BelongsTo
    {
        return $this->belongsTo(Gig::class, 'converted_gig_id');
    }

    /**
     * Return cover history entries enriched with live public storage URLs.
     *
     * @return list<array<string, mixed>>
     */
    public function coverHistoryWithUrls(): array
    {
        $history = is_array($this->cover_history) ? $this->cover_history : [];
        $items = [];

        foreach ($history as $entry) {
            $path = is_string($entry['path'] ?? null) ? $entry['path'] : '';
            if ($path === '') {
                continue;
            }
            $disk = is_string($entry['disk'] ?? null) && $entry['disk'] !== ''
                ? $entry['disk']
                : $this->cover_image_disk;

            $items[] = [
                'path' => $path,
                'url' => Storage::disk($disk)->url($path),
                'width' => (int) ($entry['width'] ?? 1280),
                'height' => (int) ($entry['height'] ?? 769),
                'model_used' => (string) ($entry['model_used'] ?? 'built_in_studio'),
                'image_provider' => (string) ($entry['image_provider'] ?? 'openrouter_ai'),
                'prompt' => is_string($entry['prompt'] ?? null) ? $entry['prompt'] : null,
                'voice_transcript' => is_string($entry['voice_transcript'] ?? null) ? $entry['voice_transcript'] : null,
                'art_direction' => is_array($entry['art_direction'] ?? null) ? $entry['art_direction'] : null,
                'created_at' => is_string($entry['created_at'] ?? null) ? $entry['created_at'] : null,
                'is_active' => $path === $this->cover_image_path,
            ];
        }

        return $items;
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function coverImageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->cover_image_path
            ? Storage::disk($this->cover_image_disk)->url($this->cover_image_path)
            : null);
    }
}
