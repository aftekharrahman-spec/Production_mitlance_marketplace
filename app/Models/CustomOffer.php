<?php

namespace App\Models;

use App\Enums\CustomOfferStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $conversation_id
 * @property int $seller_id
 * @property int $buyer_id
 * @property int $gig_id
 * @property string $title
 * @property string $description
 * @property int $price_cents
 * @property int $delivery_days
 * @property int|null $revisions
 * @property CarbonImmutable|null $expires_at
 * @property CustomOfferStatus $status
 * @property int|null $order_id
 * @property CarbonImmutable|null $responded_at
 */
class CustomOffer extends Model
{
    protected $fillable = [
        'conversation_id',
        'seller_id',
        'buyer_id',
        'gig_id',
        'title',
        'description',
        'price_cents',
        'delivery_days',
        'revisions',
        'expires_at',
        'status',
        'order_id',
        'responded_at',
    ];

    protected $attributes = [
        'status' => CustomOfferStatus::Pending->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'delivery_days' => 'integer',
            'revisions' => 'integer',
            'expires_at' => 'immutable_datetime',
            'status' => CustomOfferStatus::class,
            'responded_at' => 'immutable_datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * @return BelongsTo<Gig, $this>
     */
    public function gig(): BelongsTo
    {
        return $this->belongsTo(Gig::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
