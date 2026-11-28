<?php

namespace App\Models;

use App\Enums\ContestBidStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $contest_id
 * @property int $seller_id
 * @property int $bidcoins_spent
 * @property int $boost_count
 * @property int|null $proposed_price_cents
 * @property int $delivery_days
 * @property string $pitch
 * @property string|null $deliverable_highlights
 * @property string|null $portfolio_url
 * @property float $application_score
 * @property int|null $buyer_rating
 * @property string|null $buyer_note
 * @property ContestBidStatus $status
 * @property CarbonImmutable|null $awarded_at
 * @property CarbonImmutable|null $withdrawn_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Contest $contest
 * @property-read User $seller
 */
class ContestBid extends Model
{
    protected $fillable = [
        'contest_id',
        'seller_id',
        'bidcoins_spent',
        'boost_count',
        'proposed_price_cents',
        'delivery_days',
        'pitch',
        'deliverable_highlights',
        'portfolio_url',
        'application_score',
        'buyer_rating',
        'buyer_note',
        'status',
        'awarded_at',
        'withdrawn_at',
    ];

    protected $attributes = [
        'boost_count' => 0,
        'delivery_days' => 7,
        'application_score' => 0.00,
        'status' => 'submitted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bidcoins_spent' => 'integer',
            'boost_count' => 'integer',
            'proposed_price_cents' => 'integer',
            'delivery_days' => 'integer',
            'application_score' => 'float',
            'buyer_rating' => 'integer',
            'status' => ContestBidStatus::class,
            'awarded_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Contest, $this>
     */
    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }
}
