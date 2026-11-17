<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $code
 * @property string $name
 * @property string $symbol
 * @property float $rate_from_usd
 * @property int $decimal_places
 * @property bool $is_base
 * @property bool $is_active
 * @property CarbonImmutable|null $rate_updated_at
 */
class Currency extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    protected $fillable = [
        'code',
        'name',
        'symbol',
        'rate_from_usd',
        'decimal_places',
        'is_base',
        'is_active',
        'rate_updated_at',
    ];

    protected $attributes = [
        'rate_from_usd' => 1.0,
        'decimal_places' => 2,
        'is_base' => false,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_from_usd' => 'float',
            'decimal_places' => 'integer',
            'is_base' => 'boolean',
            'is_active' => 'boolean',
            'rate_updated_at' => 'immutable_datetime',
        ];
    }
}
