<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $attribute_id
 * @property string $label
 * @property string $slug
 * @property int $sort_order
 */
class GigMetadataOption extends Model
{
    protected $fillable = ['attribute_id', 'label', 'slug', 'sort_order'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /**
     * @return BelongsTo<GigMetadataAttribute, $this>
     */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(GigMetadataAttribute::class, 'attribute_id');
    }
}
