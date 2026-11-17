<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int|null $order_id
 * @property string $purpose
 * @property int|null $contract_id
 * @property int|null $contract_milestone_id
 * @property int|null $contract_timesheet_id
 * @property int $buyer_id
 * @property string $gateway
 * @property string|null $provider_payment_id
 * @property string|null $provider_session_id
 * @property string $idempotency_key
 * @property int $amount_cents
 * @property int $refunded_cents
 * @property string $currency
 * @property PaymentStatus $status
 * @property array<string, mixed>|null $payload
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $refunded_at
 */
class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'purpose',
        'contract_id',
        'contract_milestone_id',
        'contract_timesheet_id',
        'buyer_id',
        'gateway',
        'provider_payment_id',
        'provider_session_id',
        'idempotency_key',
        'amount_cents',
        'refunded_cents',
        'currency',
        'status',
        'payload',
        'paid_at',
        'refunded_at',
    ];

    protected $attributes = [
        'purpose' => 'order',
        'refunded_cents' => 0,
        'currency' => 'USD',
        'status' => PaymentStatus::Pending->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'refunded_cents' => 'integer',
            'status' => PaymentStatus::class,
            'payload' => 'array',
            'paid_at' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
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
     * @return BelongsTo<ContractMilestone, $this>
     */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ContractMilestone::class, 'contract_milestone_id');
    }

    /**
     * @return BelongsTo<ContractTimesheet, $this>
     */
    public function timesheet(): BelongsTo
    {
        return $this->belongsTo(ContractTimesheet::class, 'contract_timesheet_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
