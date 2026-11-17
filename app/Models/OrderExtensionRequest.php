<?php

namespace App\Models;

use App\Enums\OrderRequestStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property int $seller_id
 * @property int $extra_days
 * @property string $reason
 * @property OrderRequestStatus $status
 * @property CarbonImmutable|null $responded_at
 */
class OrderExtensionRequest extends Model
{
    protected $fillable = [
        'order_id',
        'seller_id',
        'extra_days',
        'reason',
        'status',
        'responded_at',
    ];

    protected $attributes = [
        'status' => OrderRequestStatus::Pending->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'extra_days' => 'integer',
            'status' => OrderRequestStatus::class,
            'responded_at' => 'immutable_datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }
}
