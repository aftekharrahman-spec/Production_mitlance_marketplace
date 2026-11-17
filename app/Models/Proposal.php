<?php

namespace App\Models;

use App\Enums\ProposalStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $project_job_id
 * @property int $seller_id
 * @property string $cover_letter
 * @property int $bid_amount_cents
 * @property int|null $estimated_days
 * @property array<int, array{title: string, amount_cents: int, due_days?: int|null}>|null $proposed_milestones
 * @property array<int, array{disk: string, path: string, original_name: string, mime_type: string, size_bytes: int}>|null $attachments
 * @property int $connects_spent
 * @property ProposalStatus $status
 * @property string|null $buyer_note
 * @property CarbonImmutable|null $shortlisted_at
 * @property CarbonImmutable|null $hired_at
 * @property CarbonImmutable|null $withdrawn_at
 * @property CarbonImmutable|null $created_at
 */
class Proposal extends Model
{
    protected $fillable = [
        'project_job_id',
        'seller_id',
        'cover_letter',
        'bid_amount_cents',
        'estimated_days',
        'proposed_milestones',
        'attachments',
        'connects_spent',
        'status',
        'buyer_note',
        'shortlisted_at',
        'hired_at',
        'withdrawn_at',
    ];

    protected $attributes = [
        'connects_spent' => 0,
        'status' => ProposalStatus::Submitted->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bid_amount_cents' => 'integer',
            'estimated_days' => 'integer',
            'proposed_milestones' => 'array',
            'attachments' => 'array',
            'connects_spent' => 'integer',
            'status' => ProposalStatus::class,
            'shortlisted_at' => 'immutable_datetime',
            'hired_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ProjectJob, $this>
     */
    public function job(): BelongsTo
    {
        return $this->belongsTo(ProjectJob::class, 'project_job_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * @return HasOne<Contract, $this>
     */
    public function contract(): HasOne
    {
        return $this->hasOne(Contract::class, 'proposal_id');
    }
}
