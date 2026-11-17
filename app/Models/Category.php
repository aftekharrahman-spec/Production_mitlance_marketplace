<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property int $level
 * @property string $name
 * @property string $slug
 * @property string|null $icon
 * @property string|null $description
 * @property bool $service_type_required
 * @property bool $is_active
 * @property int $sort_order
 */
class Category extends Model
{
    protected $fillable = [
        'parent_id',
        'level',
        'name',
        'slug',
        'icon',
        'description',
        'service_type_required',
        'is_active',
        'sort_order',
    ];

    protected $attributes = [
        'service_type_required' => false,
        'is_active' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'service_type_required' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Used by Laravel implicit scoped route binding for `/categories/{category}/{subcategory}`.
     *
     * @return HasMany<Category, $this>
     */
    public function subcategories(): HasMany
    {
        return $this->children()->where('level', 2);
    }

    /**
     * @return HasMany<GigMetadataAttribute, $this>
     */
    public function metadataAttributes(): HasMany
    {
        return $this->hasMany(GigMetadataAttribute::class, 'category_id')->orderBy('sort_order');
    }

    /**
     * @return HasMany<CategoryPackageFeature, $this>
     */
    public function packageFeatures(): HasMany
    {
        return $this->hasMany(CategoryPackageFeature::class, 'category_id')->orderBy('sort_order');
    }

    /**
     * @return HasMany<Skill, $this>
     */
    public function skills(): HasMany
    {
        return $this->hasMany(Skill::class, 'category_id');
    }
}
