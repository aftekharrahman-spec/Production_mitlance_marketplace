<?php

namespace App\Models;

use App\Enums\OrderRequestStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property int $requested_by
 * @property string $reason
 * @property OrderRequestStatus $status
 * @property int|null $responded_by
 * @property CarbonImmutable|null $responded_at
 */
class OrderCancellationRequest extends Model
{
    protected $fillable = [
        'order_id',
        'requested_by',
        'reason',
        'status',
        'responded_by',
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
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }
}
