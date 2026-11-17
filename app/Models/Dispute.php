<?php

namespace App\Models;

use App\Enums\DisputeResolution;
use App\Enums\DisputeStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $dispute_number
 * @property int|null $order_id
 * @property int|null $contract_id
 * @property int|null $contract_milestone_id
 * @property int $opened_by
 * @property int $buyer_id
 * @property int $seller_id
 * @property int|null $assigned_agent_id
 * @property string $reason_category
 * @property string $summary
 * @property string $description
 * @property string $previous_target_status
 * @property int $escrow_amount_cents
 * @property int $buyer_refund_cents
 * @property int $seller_payout_cents
 * @property int $platform_fee_cents
 * @property DisputeStatus $status
 * @property DisputeResolution|null $resolution_type
 * @property string|null $resolution_note
 * @property int|null $escalated_by
 * @property CarbonImmutable|null $escalated_at
 * @property int|null $resolved_by
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $created_at
 */
class Dispute extends Model
{
    protected $fillable = [
        'dispute_number',
        'order_id',
        'contract_id',
        'contract_milestone_id',
        'opened_by',
        'buyer_id',
        'seller_id',
        'assigned_agent_id',
        'reason_category',
        'summary',
        'description',
        'previous_target_status',
        'escrow_amount_cents',
        'buyer_refund_cents',
        'seller_payout_cents',
        'platform_fee_cents',
        'status',
        'resolution_type',
        'resolution_note',
        'escalated_by',
        'escalated_at',
        'resolved_by',
        'resolved_at',
        'closed_at',
    ];

    protected $attributes = [
        'buyer_refund_cents' => 0,
        'seller_payout_cents' => 0,
        'platform_fee_cents' => 0,
        'status' => DisputeStatus::Open->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'escrow_amount_cents' => 'integer',
            'buyer_refund_cents' => 'integer',
            'seller_payout_cents' => 'integer',
            'platform_fee_cents' => 'integer',
            'status' => DisputeStatus::class,
            'resolution_type' => DisputeResolution::class,
            'escalated_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    public static function generateDisputeNumber(): string
    {
        do {
            $candidate = 'DSP-'.now()->format('Y').'-'.Str::upper(Str::random(6));
        } while (self::query()->where('dispute_number', $candidate)->exists());

        return $candidate;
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
     * @return BelongsTo<User, $this>
     */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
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
    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_agent_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * @return HasMany<DisputeEvidence, $this>
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(DisputeEvidence::class)->orderBy('id');
    }
}
