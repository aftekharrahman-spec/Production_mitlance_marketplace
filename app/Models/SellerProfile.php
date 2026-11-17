<?php

namespace App\Models;

use App\Enums\SellerLevel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string $display_name
 * @property string|null $tagline
 * @property string|null $bio
 * @property SellerLevel $level
 * @property array<int, array{language: string, level: string}> $languages
 * @property array<int, array{school: string, degree: string, title: string, year: string}> $education
 * @property array<int, array{name: string, issuer: string, year: string}> $certifications
 * @property array<int, string> $portfolio_urls
 * @property string $availability_status
 * @property int|null $response_time_minutes
 * @property float $completion_rate
 * @property float $on_time_rate
 * @property float|null $rating_avg
 * @property int $reviews_count
 * @property int $completed_orders_count
 * @property int $onboarding_step
 * @property CarbonImmutable|null $onboarding_completed_at
 * @property bool $is_pro_verified
 */
class SellerProfile extends Model
{
    protected $fillable = [
        'user_id',
        'display_name',
        'tagline',
        'bio',
        'languages',
        'education',
        'certifications',
        'portfolio_urls',
        'availability_status',
        'onboarding_step',
    ];

    protected $attributes = [
        'level' => 'new',
        'availability_status' => 'available',
        'completion_rate' => 100.00,
        'on_time_rate' => 100.00,
        'reviews_count' => 0,
        'completed_orders_count' => 0,
        'onboarding_step' => 1,
        'is_pro_verified' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => SellerLevel::class,
            'languages' => 'array',
            'education' => 'array',
            'certifications' => 'array',
            'portfolio_urls' => 'array',
            'completion_rate' => 'float',
            'on_time_rate' => 'float',
            'rating_avg' => 'float',
            'reviews_count' => 'integer',
            'completed_orders_count' => 'integer',
            'onboarding_step' => 'integer',
            'onboarding_completed_at' => 'datetime',
            'is_pro_verified' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<Skill, $this>
     */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'seller_skill')
            ->withPivot('experience_level')
            ->withTimestamps();
    }

    public function hasCompletedOnboarding(): bool
    {
        return $this->onboarding_completed_at !== null;
    }
}
