<?php

namespace App\Models;

use App\Enums\ContractStatus;
use App\Enums\JobContractType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $contract_number
 * @property int|null $project_job_id
 * @property int|null $proposal_id
 * @property int $buyer_id
 * @property int $seller_id
 * @property string $title
 * @property string|null $description
 * @property JobContractType $contract_type
 * @property int $agreed_amount_cents
 * @property int|null $weekly_hour_limit
 * @property ContractStatus $status
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable|null $created_at
 */
class Contract extends Model
{
    protected $fillable = [
        'contract_number',
        'project_job_id',
        'proposal_id',
        'buyer_id',
        'seller_id',
        'title',
        'description',
        'contract_type',
        'agreed_amount_cents',
        'weekly_hour_limit',
        'status',
        'started_at',
        'completed_at',
        'ended_at',
    ];

    protected $attributes = [
        'status' => ContractStatus::Active->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contract_type' => JobContractType::class,
            'agreed_amount_cents' => 'integer',
            'weekly_hour_limit' => 'integer',
            'status' => ContractStatus::class,
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    public static function generateContractNumber(): string
    {
        do {
            $candidate = 'CTR-'.now()->format('Y').'-'.Str::upper(Str::random(6));
        } while (self::query()->where('contract_number', $candidate)->exists());

        return $candidate;
    }

    /**
     * @return BelongsTo<ProjectJob, $this>
     */
    public function job(): BelongsTo
    {
        return $this->belongsTo(ProjectJob::class, 'project_job_id');
    }

    /**
     * @return BelongsTo<Proposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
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
     * @return HasMany<ContractMilestone, $this>
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(ContractMilestone::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ContractTimesheet, $this>
     */
    public function timesheets(): HasMany
    {
        return $this->hasMany(ContractTimesheet::class)->orderByDesc('week_start');
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)->orderBy('id');
    }

    /**
     * @return HasOne<Dispute, $this>
     */
    public function dispute(): HasOne
    {
        return $this->hasOne(Dispute::class)->latestOfMany();
    }
}
