<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $gig_id
 * @property string $stat_date
 * @property int $impressions_count
 * @property int $clicks_count
 * @property int $orders_count
 * @property int $cancelled_orders_count
 * @property int $saves_count
 * @property int $revenue_cents
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class GigDailyStat extends Model
{
    protected $fillable = [
        'gig_id',
        'stat_date',
        'impressions_count',
        'clicks_count',
        'orders_count',
        'cancelled_orders_count',
        'saves_count',
        'revenue_cents',
    ];

    protected $attributes = [
        'impressions_count' => 0,
        'clicks_count' => 0,
        'orders_count' => 0,
        'cancelled_orders_count' => 0,
        'saves_count' => 0,
        'revenue_cents' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'impressions_count' => 'integer',
            'clicks_count' => 'integer',
            'orders_count' => 'integer',
            'cancelled_orders_count' => 'integer',
            'saves_count' => 'integer',
            'revenue_cents' => 'integer',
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
