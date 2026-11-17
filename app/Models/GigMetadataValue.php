<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $gig_id
 * @property int $attribute_id
 * @property int $option_id
 */
class GigMetadataValue extends Model
{
    protected $fillable = ['gig_id', 'attribute_id', 'option_id'];

    /**
     * @return BelongsTo<Gig, $this>
     */
    public function gig(): BelongsTo
    {
        return $this->belongsTo(Gig::class);
    }

    /**
     * @return BelongsTo<GigMetadataAttribute, $this>
     */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(GigMetadataAttribute::class, 'attribute_id');
    }

    /**
     * @return BelongsTo<GigMetadataOption, $this>
     */
    public function option(): BelongsTo
    {
        return $this->belongsTo(GigMetadataOption::class, 'option_id');
    }
}
