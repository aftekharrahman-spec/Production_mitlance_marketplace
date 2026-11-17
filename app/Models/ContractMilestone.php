<?php

namespace App\Models;

use App\Enums\MilestoneStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $contract_id
 * @property string $title
 * @property string|null $description
 * @property int $amount_cents
 * @property int $sort_order
 * @property CarbonImmutable|null $due_date
 * @property MilestoneStatus $status
 * @property int $buyer_fee_cents
 * @property int $seller_commission_cents
 * @property int $seller_net_cents
 * @property int $total_cents
 * @property string|null $submission_note
 * @property array<int, array{disk: string, path: string, original_name: string, mime_type: string, size_bytes: int}>|null $submissions
 * @property string|null $revision_note
 * @property CarbonImmutable|null $funded_at
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $refunded_at
 */
class ContractMilestone extends Model
{
    protected $fillable = [
        'contract_id',
        'title',
        'description',
        'amount_cents',
        'sort_order',
        'due_date',
        'status',
        'buyer_fee_cents',
        'seller_commission_cents',
        'seller_net_cents',
        'total_cents',
        'submission_note',
        'submissions',
        'revision_note',
        'funded_at',
        'submitted_at',
        'approved_at',
        'refunded_at',
    ];

    protected $attributes = [
        'sort_order' => 0,
        'status' => MilestoneStatus::Draft->value,
        'buyer_fee_cents' => 0,
        'seller_commission_cents' => 0,
        'seller_net_cents' => 0,
        'total_cents' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'sort_order' => 'integer',
            'due_date' => 'immutable_date',
            'status' => MilestoneStatus::class,
            'buyer_fee_cents' => 'integer',
            'seller_commission_cents' => 'integer',
            'seller_net_cents' => 'integer',
            'total_cents' => 'integer',
            'submissions' => 'array',
            'funded_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
