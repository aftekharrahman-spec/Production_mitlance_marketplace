<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $order_id
 * @property int|null $contract_id
 * @property int|null $gig_id
 * @property int $reviewer_id
 * @property int $reviewee_id
 * @property string $reviewer_role
 * @property int $rating_communication
 * @property int $rating_quality
 * @property int $rating_value
 * @property float $overall_rating
 * @property string $comment
 * @property string|null $reply
 * @property CarbonImmutable|null $replied_at
 * @property bool $is_public
 * @property CarbonImmutable|null $created_at
 */
class Review extends Model
{
    protected $fillable = [
        'order_id',
        'contract_id',
        'gig_id',
        'reviewer_id',
        'reviewee_id',
        'reviewer_role',
        'rating_communication',
        'rating_quality',
        'rating_value',
        'overall_rating',
        'comment',
        'reply',
        'replied_at',
        'is_public',
    ];

    protected $attributes = [
        'is_public' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating_communication' => 'integer',
            'rating_quality' => 'integer',
            'rating_value' => 'integer',
            'overall_rating' => 'float',
            'replied_at' => 'immutable_datetime',
            'is_public' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return BelongsTo<Gig, $this>
     */
    public function gig(): BelongsTo
    {
        return $this->belongsTo(Gig::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewee_id');
    }
}
