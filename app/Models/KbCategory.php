<?php

namespace App\Models;

use App\Enums\KbArticleStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $icon
 * @property string $audience
 * @property int $sort_order
 * @property bool $is_active
 */
class KbCategory extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'icon',
        'audience',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<KbArticle, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(KbArticle::class);
    }

    /**
     * @return HasMany<KbArticle, $this>
     */
    public function publishedArticles(): HasMany
    {
        return $this->hasMany(KbArticle::class)->where('status', KbArticleStatus::Published->value);
    }
}
