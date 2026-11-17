<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $invoice_number
 * @property int $user_id
 * @property int|null $counterparty_id
 * @property int|null $payment_id
 * @property int|null $order_id
 * @property int|null $contract_id
 * @property string $purpose
 * @property int $subtotal_cents
 * @property int $fee_cents
 * @property int $tax_cents
 * @property int $total_cents
 * @property string $currency
 * @property array<string, mixed> $billing_details
 * @property array<int, array{description: string, qty: int, unit_cents: int, total_cents: int}> $line_items
 * @property InvoiceStatus $status
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable|null $refunded_at
 */
class Invoice extends Model
{
    protected $fillable = [
        'invoice_number',
        'user_id',
        'counterparty_id',
        'payment_id',
        'order_id',
        'contract_id',
        'purpose',
        'subtotal_cents',
        'fee_cents',
        'tax_cents',
        'total_cents',
        'currency',
        'billing_details',
        'line_items',
        'status',
        'issued_at',
        'refunded_at',
    ];

    protected $attributes = [
        'fee_cents' => 0,
        'tax_cents' => 0,
        'currency' => 'USD',
        'status' => InvoiceStatus::Issued->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subtotal_cents' => 'integer',
            'fee_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
            'billing_details' => 'array',
            'line_items' => 'array',
            'status' => InvoiceStatus::class,
            'issued_at' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
        ];
    }

    public static function generateInvoiceNumber(): string
    {
        do {
            $candidate = 'INV-'.now()->format('Y').'-'.Str::upper(Str::random(6));
        } while (self::query()->where('invoice_number', $candidate)->exists());

        return $candidate;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counterparty_id');
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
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
}
