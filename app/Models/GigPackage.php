<?php

namespace App\Models;

use App\Enums\GigPackageTier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $gig_id
 * @property GigPackageTier $tier
 * @property string $name
 * @property string $description
 * @property int $delivery_days
 * @property int|null $revisions
 * @property int $price_cents
 * @property array<string, bool|int>|null $features
 * @property bool $is_active
 */
class GigPackage extends Model
{
    protected $fillable = [
        'gig_id',
        'tier',
        'name',
        'description',
        'delivery_days',
        'revisions',
        'price_cents',
        'features',
        'is_active',
    ];

    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tier' => GigPackageTier::class,
            'delivery_days' => 'integer',
            'revisions' => 'integer',
            'price_cents' => 'integer',
            'features' => 'array',
            'is_active' => 'boolean',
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
