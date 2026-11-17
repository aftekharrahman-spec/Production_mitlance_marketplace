<?php

namespace App\Models;

use App\Enums\KbArticleStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $kb_category_id
 * @property int|null $author_id
 * @property string $title
 * @property string $slug
 * @property string $excerpt
 * @property string $body_html
 * @property KbArticleStatus $status
 * @property bool $is_featured
 * @property int $helpful_yes
 * @property int $helpful_no
 * @property int $views_count
 * @property CarbonImmutable|null $published_at
 */
class KbArticle extends Model
{
    protected $fillable = [
        'kb_category_id',
        'author_id',
        'title',
        'slug',
        'excerpt',
        'body_html',
        'status',
        'is_featured',
        'helpful_yes',
        'helpful_no',
        'views_count',
        'published_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => KbArticleStatus::class,
            'is_featured' => 'boolean',
            'helpful_yes' => 'integer',
            'helpful_no' => 'integer',
            'views_count' => 'integer',
            'published_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', KbArticleStatus::Published->value);
    }

    /**
     * @return BelongsTo<KbCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(KbCategory::class, 'kb_category_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
