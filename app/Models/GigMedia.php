<?php

namespace App\Models;

use App\Enums\GigMediaType;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $gig_id
 * @property GigMediaType $type
 * @property string $disk
 * @property string $path
 * @property string|null $thumbnail_path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property int|null $width
 * @property int|null $height
 * @property int|null $duration_seconds
 * @property int $sort_order
 * @property-read string $url
 * @property-read string|null $thumbnail_url
 */
class GigMedia extends Model
{
    protected $table = 'gig_media';

    protected $fillable = [
        'gig_id',
        'type',
        'disk',
        'path',
        'thumbnail_path',
        'original_name',
        'mime_type',
        'size_bytes',
        'width',
        'height',
        'duration_seconds',
        'sort_order',
    ];

    protected $attributes = [
        'disk' => 'public',
        'thumbnail_path' => null,
        'width' => null,
        'height' => null,
        'duration_seconds' => null,
        'sort_order' => 0,
    ];

    protected $appends = ['url', 'thumbnail_url'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => GigMediaType::class,
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration_seconds' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Gig, $this>
     */
    public function gig(): BelongsTo
    {
        return $this->belongsTo(Gig::class);
    }

    /**
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => Storage::disk($this->disk)->url($this->path));
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function thumbnailUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->thumbnail_path
            ? Storage::disk($this->disk)->url($this->thumbnail_path)
            : null);
    }
}
