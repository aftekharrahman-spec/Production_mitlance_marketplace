<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $category_id
 * @property string $key
 * @property string $label
 * @property string $value_type
 * @property int|null $max_value
 * @property int $sort_order
 */
class CategoryPackageFeature extends Model
{
    protected $fillable = ['category_id', 'key', 'label', 'value_type', 'max_value', 'sort_order'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_value' => 'integer',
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
}
