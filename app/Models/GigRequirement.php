<?php

namespace App\Models;

use App\Enums\GigRequirementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $gig_id
 * @property string $question
 * @property GigRequirementType $type
 * @property array<int, string>|null $options
 * @property bool $allow_multiple
 * @property bool $is_required
 * @property int $sort_order
 */
class GigRequirement extends Model
{
    protected $fillable = [
        'gig_id',
        'question',
        'type',
        'options',
        'allow_multiple',
        'is_required',
        'sort_order',
    ];

    protected $attributes = [
        'allow_multiple' => false,
        'is_required' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => GigRequirementType::class,
            'options' => 'array',
            'allow_multiple' => 'boolean',
            'is_required' => 'boolean',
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
}
