<?php

namespace App\Models;

use App\Enums\ContestStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $contest_number
 * @property int $buyer_id
 * @property int $category_id
 * @property int|null $subcategory_id
 * @property string $title
 * @property string $slug
 * @property string $description
 * @property string|null $deliverables_summary
 * @property int $prize_cents
 * @property string $currency
 * @property int $min_bidcoins
 * @property bool $is_guaranteed
 * @property bool $is_featured
 * @property ContestStatus $status
 * @property int $bids_count
 * @property int $total_bidcoins_staked
 * @property int $highest_bidcoins
 * @property int|null $winner_bid_id
 * @property int|null $winner_user_id
 * @property int|null $awarded_contract_id
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable|null $awarded_at
 * @property CarbonImmutable|null $closed_at
 * @property string|null $moderation_note
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $buyer
 * @property-read Category $category
 * @property-read Category|null $subcategory
 * @property-read User|null $winnerUser
 * @property-read ContestBid|null $winnerBid
 * @property-read Collection<int, Skill> $skills
 * @property-read Collection<int, ContestBid> $bids
 */
class Contest extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'contest_number',
        'buyer_id',
        'category_id',
        'subcategory_id',
        'title',
        'slug',
        'description',
        'deliverables_summary',
        'prize_cents',
        'currency',
        'min_bidcoins',
        'is_guaranteed',
        'starts_at',
        'ends_at',
    ];

    protected $attributes = [
        'currency' => 'USD',
        'min_bidcoins' => 5,
        'is_guaranteed' => false,
        'is_featured' => false,
        'status' => 'open',
        'bids_count' => 0,
        'total_bidcoins_staked' => 0,
        'highest_bidcoins' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prize_cents' => 'integer',
            'min_bidcoins' => 'integer',
            'is_guaranteed' => 'boolean',
            'is_featured' => 'boolean',
            'status' => ContestStatus::class,
            'bids_count' => 'integer',
            'total_bidcoins_staked' => 'integer',
            'highest_bidcoins' => 'integer',
            'winner_bid_id' => 'integer',
            'winner_user_id' => 'integer',
            'awarded_contract_id' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'awarded_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    public static function generateContestNumber(): string
    {
        $prefix = 'CNT-'.now()->format('Y').'-';
        for ($attempt = 0; $attempt < 12; $attempt++) {
            $candidate = $prefix.strtoupper(Str::random(6));
            if (! self::withTrashed()->where('contest_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return $prefix.strtoupper(Str::random(10));
    }

    public static function generateSlug(string $title): string
    {
        $base = Str::slug(Str::limit($title, 120, '')) ?: 'project-contest';
        $suffix = strtolower(Str::random(6));
        $candidate = "{$base}-{$suffix}";

        while (self::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = "{$base}-".strtolower(Str::random(8));
        }

        return $candidate;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePubliclyBrowseable(Builder $query): Builder
    {
        return $query->whereIn('status', [
            ContestStatus::Open->value,
            ContestStatus::Judging->value,
            ContestStatus::Awarded->value,
        ]);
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
     * @return BelongsTo<User, $this>
     */
    public function winnerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'winner_user_id');
    }

    /**
     * @return BelongsTo<ContestBid, $this>
     */
    public function winnerBid(): BelongsTo
    {
        return $this->belongsTo(ContestBid::class, 'winner_bid_id');
    }

    /**
     * @return BelongsToMany<Skill, $this>
     */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'contest_skill');
    }

    /**
     * @return HasMany<ContestBid, $this>
     */
    public function bids(): HasMany
    {
        return $this->hasMany(ContestBid::class);
    }

    public function isAcceptingBidsNow(): bool
    {
        return $this->status->acceptsBids() && $this->ends_at->isFuture();
    }
}
