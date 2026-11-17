<?php

namespace App\Models;

use App\Enums\JobContractType;
use App\Enums\JobDuration;
use App\Enums\JobExperienceLevel;
use App\Enums\JobStatus;
use App\Enums\JobVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $buyer_id
 * @property int $category_id
 * @property int|null $subcategory_id
 * @property string $title
 * @property string $slug
 * @property string $description
 * @property array<int, array{disk: string, path: string, original_name: string, mime_type: string, size_bytes: int}>|null $attachments
 * @property JobContractType $contract_type
 * @property int|null $budget_min_cents
 * @property int $budget_max_cents
 * @property JobDuration $estimated_duration
 * @property JobExperienceLevel $experience_level
 * @property JobVisibility $visibility
 * @property int $connects_cost
 * @property int $proposals_count
 * @property JobStatus $status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $created_at
 */
class ProjectJob extends Model
{
    use SoftDeletes;

    protected $table = 'project_jobs';

    protected $fillable = [
        'buyer_id',
        'category_id',
        'subcategory_id',
        'title',
        'slug',
        'description',
        'attachments',
        'contract_type',
        'budget_min_cents',
        'budget_max_cents',
        'estimated_duration',
        'experience_level',
        'visibility',
        'connects_cost',
        'proposals_count',
        'status',
        'published_at',
        'closed_at',
    ];

    protected $attributes = [
        'visibility' => JobVisibility::Public->value,
        'connects_cost' => 4,
        'proposals_count' => 0,
        'status' => JobStatus::Open->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attachments' => 'array',
            'contract_type' => JobContractType::class,
            'budget_min_cents' => 'integer',
            'budget_max_cents' => 'integer',
            'estimated_duration' => JobDuration::class,
            'experience_level' => JobExperienceLevel::class,
            'visibility' => JobVisibility::class,
            'connects_cost' => 'integer',
            'proposals_count' => 'integer',
            'status' => JobStatus::class,
            'published_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    public static function generateSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 140, '');
        if ($base === '') {
            $base = 'project-job';
        }

        do {
            $candidate = $base.'-'.Str::lower(Str::random(6));
        } while (self::withTrashed()->where('slug', $candidate)->exists());

        return $candidate;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePubliclyBrowseable(Builder $query): Builder
    {
        return $query
            ->where('visibility', JobVisibility::Public->value)
            ->whereIn('status', [JobStatus::Open->value, JobStatus::InReview->value]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'subcategory_id');
    }

    /**
     * @return BelongsToMany<Skill, $this>
     */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'project_job_skill', 'project_job_id', 'skill_id');
    }

    /**
     * @return HasMany<ProjectJobInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(ProjectJobInvitation::class, 'project_job_id');
    }

    /**
     * @return HasMany<Proposal, $this>
     */
    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'project_job_id')->latest('id');
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'project_job_id');
    }
}
