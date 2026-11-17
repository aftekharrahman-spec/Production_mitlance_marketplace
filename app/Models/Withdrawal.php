<?php

namespace App\Models;

use App\Enums\WithdrawalStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $withdrawal_number
 * @property int $user_id
 * @property int|null $payout_method_id
 * @property int $amount_cents
 * @property int $fee_cents
 * @property int $net_payout_cents
 * @property string $currency
 * @property array{id: int, type: string, type_label: string, label: string, masked_account: string} $payout_method_snapshot
 * @property WithdrawalStatus $status
 * @property string|null $seller_note
 * @property string|null $admin_note
 * @property string|null $provider_reference
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $rejected_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $created_at
 */
class Withdrawal extends Model
{
    protected $fillable = [
        'withdrawal_number',
        'user_id',
        'payout_method_id',
        'amount_cents',
        'fee_cents',
        'net_payout_cents',
        'currency',
        'payout_method_snapshot',
        'status',
        'seller_note',
        'admin_note',
        'provider_reference',
        'reviewed_by',
        'reviewed_at',
        'paid_at',
        'rejected_at',
        'cancelled_at',
    ];

    protected $attributes = [
        'fee_cents' => 0,
        'currency' => 'USD',
        'status' => WithdrawalStatus::Pending->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'fee_cents' => 'integer',
            'net_payout_cents' => 'integer',
            'payout_method_snapshot' => 'array',
            'status' => WithdrawalStatus::class,
            'reviewed_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public static function generateWithdrawalNumber(): string
    {
        do {
            $candidate = 'WDR-'.now()->format('Y').'-'.Str::upper(Str::random(6));
        } while (self::query()->where('withdrawal_number', $candidate)->exists());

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
     * @return BelongsTo<PayoutMethod, $this>
     */
    public function payoutMethod(): BelongsTo
    {
        return $this->belongsTo(PayoutMethod::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
