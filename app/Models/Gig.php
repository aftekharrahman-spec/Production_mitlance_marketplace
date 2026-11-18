<?php

namespace App\Models;

use App\Enums\GigStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GigFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $category_id
 * @property int|null $subcategory_id
 * @property int|null $service_type_id
 * @property string $title
 * @property string $slug
 * @property string|null $description_html
 * @property string|null $description_text
 * @property bool $has_three_packages
 * @property GigStatus $status
 * @property string|null $rejection_reason
 * @property CarbonImmutable|null $originality_declared_at
 * @property int $current_step
 * @property array<int, int> $completed_steps
 * @property int|null $min_price_cents
 * @property int $impressions_count
 * @property int $clicks_count
 * @property int $orders_count
 * @property float $ranking_score
 * @property array<string, mixed>|null $ranking_breakdown
 * @property bool $is_featured
 * @property float $admin_boost_score
 * @property int $saves_count
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $ranked_at
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 */
class Gig extends Model
{
    /** @use HasFactory<GigFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'category_id',
        'subcategory_id',
        'service_type_id',
        'title',
        'slug',
        'description_html',
        'description_text',
        'has_three_packages',
        'originality_declared_at',
        'current_step',
        'completed_steps',
        'min_price_cents',
        'ranking_score',
        'ranking_breakdown',
        'is_featured',
        'admin_boost_score',
        'saves_count',
        'ranked_at',
    ];

    protected $attributes = [
        'has_three_packages' => true,
        'status' => 'draft',
        'current_step' => 1,
        'impressions_count' => 0,
        'clicks_count' => 0,
        'orders_count' => 0,
        'ranking_score' => 50.0,
        'is_featured' => false,
        'admin_boost_score' => 0.0,
        'saves_count' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'has_three_packages' => 'boolean',
            'status' => GigStatus::class,
            'originality_declared_at' => 'datetime',
            'current_step' => 'integer',
            'completed_steps' => 'array',
            'min_price_cents' => 'integer',
            'impressions_count' => 'integer',
            'clicks_count' => 'integer',
            'orders_count' => 'integer',
            'ranking_score' => 'float',
            'ranking_breakdown' => 'array',
            'is_featured' => 'boolean',
            'admin_boost_score' => 'float',
            'saves_count' => 'integer',
            'published_at' => 'datetime',
            'ranked_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'subcategory_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'service_type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasMany<GigPackage, $this>
     */
    public function packages(): HasMany
    {
        return $this->hasMany(GigPackage::class);
    }

    /**
     * @return HasMany<GigMetadataValue, $this>
     */
    public function metadataValues(): HasMany
    {
        return $this->hasMany(GigMetadataValue::class);
    }

    /**
     * @return HasMany<GigTag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(GigTag::class);
    }

    /**
     * @return HasMany<GigExtra, $this>
     */
    public function extras(): HasMany
    {
        return $this->hasMany(GigExtra::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<GigFaq, $this>
     */
    public function faqs(): HasMany
    {
        return $this->hasMany(GigFaq::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<GigRequirement, $this>
     */
    public function requirements(): HasMany
    {
        return $this->hasMany(GigRequirement::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<GigMedia, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(GigMedia::class)->orderBy('sort_order');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function savedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_gigs')->withTimestamps();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), GigStatus::Active->value);
    }

    public function markStepCompleted(int $step): void
    {
        $completed = collect($this->completed_steps ?? [])
            ->push($step)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $this->completed_steps = $completed;
        $this->current_step = max($this->current_step, min(6, $step + 1));
    }

    public function hasAllCreationStepsComplete(): bool
    {
        $completed = $this->completed_steps ?? [];

        foreach ([1, 2, 3, 4, 5] as $step) {
            if (! in_array($step, $completed, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)
            ->where('reviewer_role', 'buyer')
            ->where('is_public', true)
            ->latest('id');
    }

    /**
     * @return HasMany<GigDailyStat, $this>
     */
    public function dailyStats(): HasMany
    {
        return $this->hasMany(GigDailyStat::class)->orderBy('stat_date');
    }
}
