<?php

namespace App\Models;

use App\Enums\AccountMode;
use App\Enums\Role;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property string|null $username
 * @property string|null $avatar_path
 * @property string|null $headline
 * @property string|null $country_code
 * @property string $timezone
 * @property string $locale
 * @property string $currency
 * @property bool $is_staff
 * @property AccountMode $active_mode
 * @property UserStatus $status
 * @property-read string|null $avatar
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Privileged columns (is_staff, status, active_mode) are intentionally NOT mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'headline',
        'country_code',
        'timezone',
        'locale',
        'currency',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @var list<string>
     */
    protected $appends = ['avatar'];

    /**
     * Default attribute values keep strict Eloquent happy immediately after create().
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'avatar_path' => null,
        'headline' => null,
        'country_code' => null,
        'timezone' => 'UTC',
        'locale' => 'en',
        'currency' => 'USD',
        'is_staff' => false,
        'active_mode' => 'buyer',
        'status' => 'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
            'is_staff' => 'boolean',
            'active_mode' => AccountMode::class,
            'status' => UserStatus::class,
        ];
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function avatar(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->avatar_path
            ? Storage::disk('public')->url($this->avatar_path)
            : null);
    }

    public function isStaff(): bool
    {
        return $this->is_staff;
    }

    public function isSeller(): bool
    {
        return $this->hasRole(Role::Seller->value);
    }

    public function isInSellerMode(): bool
    {
        return $this->active_mode === AccountMode::Seller && $this->isSeller();
    }

    /**
     * The route a user lands on after authentication, based on their highest-privilege role.
     */
    public function homeRoute(): string
    {
        return match (true) {
            $this->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]) => 'admin.dashboard',
            $this->hasRole(Role::Support->value) => 'support.dashboard',
            default => 'dashboard',
        };
    }

    /**
     * Staff accounts are excluded from marketplace activity (no buying/selling).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeMarketplaceMembers(Builder $query): Builder
    {
        return $query->where('is_staff', false);
    }
}
