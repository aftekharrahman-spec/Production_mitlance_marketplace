<?php

namespace App\Models;

use App\Enums\GigExtraType;
use App\Enums\GigPackageTier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $gig_id
 * @property GigExtraType $type
 * @property GigPackageTier|null $package_tier
 * @property string $title
 * @property string|null $description
 * @property int $price_cents
 * @property int $extra_days
 * @property bool $is_enabled
 * @property int $sort_order
 */
class GigExtra extends Model
{
    protected $fillable = [
        'gig_id',
        'type',
        'package_tier',
        'title',
        'description',
        'price_cents',
        'extra_days',
        'is_enabled',
        'sort_order',
    ];

    protected $attributes = [
        'extra_days' => 0,
        'is_enabled' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => GigExtraType::class,
            'package_tier' => GigPackageTier::class,
            'price_cents' => 'integer',
            'extra_days' => 'integer',
            'is_enabled' => 'boolean',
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
