<?php

namespace App\Models;

use App\Enums\TimesheetStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $contract_id
 * @property int $seller_id
 * @property CarbonImmutable $week_start
 * @property CarbonImmutable $week_end
 * @property array<int, array{date: string, minutes: int, memo: string}> $entries
 * @property int $total_minutes
 * @property int $hourly_rate_cents
 * @property int $subtotal_cents
 * @property int $buyer_fee_cents
 * @property int $seller_commission_cents
 * @property int $seller_net_cents
 * @property int $total_cents
 * @property TimesheetStatus $status
 * @property string|null $review_note
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $paid_at
 */
class ContractTimesheet extends Model
{
    protected $fillable = [
        'contract_id',
        'seller_id',
        'week_start',
        'week_end',
        'entries',
        'total_minutes',
        'hourly_rate_cents',
        'subtotal_cents',
        'buyer_fee_cents',
        'seller_commission_cents',
        'seller_net_cents',
        'total_cents',
        'status',
        'review_note',
        'submitted_at',
        'approved_at',
        'paid_at',
    ];

    protected $attributes = [
        'buyer_fee_cents' => 0,
        'seller_commission_cents' => 0,
        'seller_net_cents' => 0,
        'total_cents' => 0,
        'status' => TimesheetStatus::Submitted->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'week_start' => 'immutable_date',
            'week_end' => 'immutable_date',
            'entries' => 'array',
            'total_minutes' => 'integer',
            'hourly_rate_cents' => 'integer',
            'subtotal_cents' => 'integer',
            'buyer_fee_cents' => 'integer',
            'seller_commission_cents' => 'integer',
            'seller_net_cents' => 'integer',
            'total_cents' => 'integer',
            'status' => TimesheetStatus::class,
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }
}
