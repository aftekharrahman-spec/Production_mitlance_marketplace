<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property string $slug
 * @property string $selection_type
 * @property bool $is_required
 * @property int $min_selections
 * @property int $max_selections
 * @property int $sort_order
 */
class GigMetadataAttribute extends Model
{
    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'selection_type',
        'is_required',
        'min_selections',
        'max_selections',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'min_selections' => 'integer',
            'max_selections' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<GigMetadataOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(GigMetadataOption::class, 'attribute_id')->orderBy('sort_order');
    }
}
