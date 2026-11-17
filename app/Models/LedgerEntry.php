<?php

namespace App\Models;

use App\Enums\LedgerBucket;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $transaction_group
 * @property int $wallet_id
 * @property int|null $order_id
 * @property int|null $contract_id
 * @property int|null $payment_id
 * @property int|null $related_entry_id
 * @property LedgerDirection $direction
 * @property LedgerBucket $bucket
 * @property LedgerEntryType $entry_type
 * @property int $amount_cents
 * @property string $currency
 * @property CarbonImmutable|null $available_at
 * @property string $description
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable|null $created_at
 */
class LedgerEntry extends Model
{
    protected $fillable = [
        'transaction_group',
        'wallet_id',
        'order_id',
        'contract_id',
        'payment_id',
        'related_entry_id',
        'direction',
        'bucket',
        'entry_type',
        'amount_cents',
        'currency',
        'available_at',
        'description',
        'meta',
    ];

    protected $attributes = [
        'currency' => 'USD',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => LedgerDirection::class,
            'bucket' => LedgerBucket::class,
            'entry_type' => LedgerEntryType::class,
            'amount_cents' => 'integer',
            'available_at' => 'immutable_datetime',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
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
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
