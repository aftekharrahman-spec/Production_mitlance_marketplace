<?php

namespace App\Models;

use App\Enums\AccountMode;
use App\Enums\KycStatus;
use App\Enums\Role;
use App\Enums\SellerLevel;
use App\Enums\UserStatus;
use App\Support\StorageDisks;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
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
 * @property int $connects_balance
 * @property int $bidcoin_balance
 * @property int $connects_balance
 * @property array<string, bool>|null $notification_preferences
 * @property CarbonImmutable|null $last_seen_at
 * @property string|null $google_id
 * @property string $auth_provider
 * @property string|null $referral_code
 * @property int|null $referred_by_user_id
 * @property CarbonImmutable|null $terms_accepted_at
 * @property string|null $signup_ip
 * @property string $registration_source
 * @property CarbonImmutable|null $created_at
 * @property-read string|null $avatar
 * @property-read SellerProfile|null $sellerProfile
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
        'connects_balance' => 60,
        'bidcoin_balance' => 0,
        'notification_preferences' => null,
        'google_id' => null,
        'auth_provider' => 'email',
        'referral_code' => null,
        'referred_by_user_id' => null,
        'terms_accepted_at' => null,
        'signup_ip' => null,
        'registration_source' => 'web',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'referred_by_user_id' => 'integer',
            'connects_balance' => 'integer',
            'bidcoin_balance' => 'integer',
            'notification_preferences' => 'array',
            'password' => 'hashed',
            'is_staff' => 'boolean',
            'active_mode' => AccountMode::class,
            'status' => UserStatus::class,
        ];
    }

    /**
     * @return array{
     *     in_app_messages: bool,
     *     email_messages: bool,
     *     push_messages: bool,
     *     in_app_orders: bool,
     *     email_orders: bool,
     *     push_orders: bool,
     *     in_app_offers: bool,
     *     email_offers: bool,
     *     push_offers: bool,
     *     in_app_announcements: bool,
     *     email_announcements: bool,
     *     push_announcements: bool
     * }
     */
    public function notificationPreferences(): array
    {
        $saved = is_array($this->notification_preferences) ? $this->notification_preferences : [];

        return [
            'in_app_messages' => (bool) ($saved['in_app_messages'] ?? true),
            'email_messages' => (bool) ($saved['email_messages'] ?? true),
            'push_messages' => (bool) ($saved['push_messages'] ?? true),
            'in_app_orders' => (bool) ($saved['in_app_orders'] ?? true),
            'email_orders' => (bool) ($saved['email_orders'] ?? true),
            'push_orders' => (bool) ($saved['push_orders'] ?? true),
            'in_app_offers' => (bool) ($saved['in_app_offers'] ?? true),
            'email_offers' => (bool) ($saved['email_offers'] ?? true),
            'push_offers' => (bool) ($saved['push_offers'] ?? true),
            'in_app_announcements' => (bool) ($saved['in_app_announcements'] ?? true),
            'email_announcements' => (bool) ($saved['email_announcements'] ?? true),
            'push_announcements' => (bool) ($saved['push_announcements'] ?? true),
        ];
    }

    public function unreadMessagesCount(): int
    {
        if ($this->isStaff()) {
            return 0;
        }

        return (int) ConversationParticipant::query()
            ->where('conversation_participants.user_id', $this->id)
            ->join('messages', 'messages.conversation_id', '=', 'conversation_participants.conversation_id')
            ->where('messages.sender_id', '!=', $this->id)
            ->whereRaw('messages.id > COALESCE(conversation_participants.last_read_message_id, 0)')
            ->count('messages.id');
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function avatar(): Attribute
    {
        return Attribute::get(fn (): ?string => StorageDisks::publicUrl($this->avatar_path));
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

    /**
     * @return HasOne<SellerProfile, $this>
     */
    public function sellerProfile(): HasOne
    {
        return $this->hasOne(SellerProfile::class);
    }

    /**
     * @return HasMany<Gig, $this>
     */
    public function gigs(): HasMany
    {
        return $this->hasMany(Gig::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function buyerOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'buyer_id');
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function sellerOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'seller_id');
    }

    /**
     * @return HasOne<Wallet, $this>
     */
    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    /**
     * @return HasMany<ConnectsTransaction, $this>
     */
    public function connectsTransactions(): HasMany
    {
        return $this->hasMany(ConnectsTransaction::class)->latest('id');
    }

    /**
     * @return HasMany<ProjectJob, $this>
     */
    public function postedJobs(): HasMany
    {
        return $this->hasMany(ProjectJob::class, 'buyer_id');
    }

    /**
     * @return HasMany<Proposal, $this>
     */
    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'seller_id');
    }

    /**
     * @return HasMany<PushSubscription, $this>
     */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class)->latest('id');
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function buyerContracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'buyer_id');
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function sellerContracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'seller_id');
    }

    /**
     * @return HasMany<PhoneVerification, $this>
     */
    public function phoneVerifications(): HasMany
    {
        return $this->hasMany(PhoneVerification::class);
    }

    /**
     * @return HasMany<KycVerification, $this>
     */
    public function kycVerifications(): HasMany
    {
        return $this->hasMany(KycVerification::class);
    }

    /**
     * @return HasOne<TaxProfile, $this>
     */
    public function taxProfile(): HasOne
    {
        return $this->hasOne(TaxProfile::class);
    }

    /**
     * @return HasMany<PayoutMethod, $this>
     */
    public function payoutMethods(): HasMany
    {
        return $this->hasMany(PayoutMethod::class);
    }

    /**
     * @return HasMany<Withdrawal, $this>
     */
    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class)->latest('id');
    }

    /**
     * @return HasOne<BillingProfile, $this>
     */
    public function billingProfile(): HasOne
    {
        return $this->hasOne(BillingProfile::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->latest('issued_at');
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviewsGiven(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewer_id')->latest('id');
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewee_id')->latest('id');
    }

    /**
     * @return HasMany<SupportTicket, $this>
     */
    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class)->latest('id');
    }

    /**
     * @return HasMany<SupportTicket, $this>
     */
    public function assignedSupportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'assigned_agent_id')->latest('id');
    }

    /**
     * @return HasMany<SupportChat, $this>
     */
    public function supportChats(): HasMany
    {
        return $this->hasMany(SupportChat::class)->latest('id');
    }

    /**
     * @return BelongsToMany<Gig, $this>
     */
    public function savedGigs(): BelongsToMany
    {
        return $this->belongsToMany(Gig::class, 'saved_gigs')->withTimestamps();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by_user_id');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function referrals(): HasMany
    {
        return $this->hasMany(User::class, 'referred_by_user_id');
    }

    /**
     * @return HasMany<RegistrationEvent, $this>
     */
    public function registrationEvents(): HasMany
    {
        return $this->hasMany(RegistrationEvent::class);
    }

    /**
     * @return HasMany<BidcoinTransaction, $this>
     */
    public function bidcoinTransactions(): HasMany
    {
        return $this->hasMany(BidcoinTransaction::class)->latest('id');
    }

    /**
     * @return HasMany<Contest, $this>
     */
    public function postedContests(): HasMany
    {
        return $this->hasMany(Contest::class, 'buyer_id')->latest('id');
    }

    /**
     * @return HasMany<ContestBid, $this>
     */
    public function contestBids(): HasMany
    {
        return $this->hasMany(ContestBid::class, 'seller_id')->latest('id');
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->greaterThanOrEqualTo(now()->subMinutes(10));
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->phoneVerifications()->whereNotNull('verified_at')->exists();
    }

    public function latestKycVerification(): ?KycVerification
    {
        return $this->kycVerifications()->latest('id')->first();
    }

    public function hasApprovedKyc(): bool
    {
        return $this->kycVerifications()->where('status', KycStatus::Approved->value)->exists();
    }

    public function hasTaxProfile(): bool
    {
        return $this->taxProfile()->exists();
    }

    public function sellerLevel(): SellerLevel
    {
        /** @var SellerProfile|null $profile */
        $profile = $this->sellerProfile;

        return $profile !== null ? $profile->level : SellerLevel::New;
    }

    /**
     * Summary of verification checklist states used in Onboarding & Gig Publish gate.
     *
     * @return array{
     *     email_verified: bool,
     *     phone_verified: bool,
     *     phone_number: string|null,
     *     kyc_status: string,
     *     kyc_rejection_reason: string|null,
     *     tax_completed: bool,
     *     payout_added: bool,
     *     rules: array{require_email: bool, require_phone: bool, require_kyc: bool, require_tax: bool, auto_approve_trusted_sellers: bool},
     *     can_publish: bool
     * }
     */
    public function verificationChecklist(): array
    {
        $rules = PlatformSetting::gigPublishRules();
        $verifiedPhone = $this->phoneVerifications()->whereNotNull('verified_at')->latest('verified_at')->first();
        $latestKyc = $this->latestKycVerification();

        $emailVerified = $this->hasVerifiedEmail();
        $phoneVerified = $verifiedPhone !== null;
        $kycStatus = $latestKyc?->status->value ?? 'none';
        $taxCompleted = $this->hasTaxProfile();

        $canPublish = (! $rules['require_email'] || $emailVerified)
            && (! $rules['require_phone'] || $phoneVerified)
            && (! $rules['require_kyc'] || $kycStatus === KycStatus::Approved->value)
            && (! $rules['require_tax'] || $taxCompleted);

        return [
            'email_verified' => $emailVerified,
            'phone_verified' => $phoneVerified,
            'phone_number' => $verifiedPhone ? "{$verifiedPhone->country_dial_code} {$verifiedPhone->phone_number}" : null,
            'kyc_status' => $kycStatus,
            'kyc_rejection_reason' => $latestKyc?->rejection_reason,
            'tax_completed' => $taxCompleted,
            'payout_added' => $this->payoutMethods()->exists(),
            'rules' => $rules,
            'can_publish' => $canPublish,
        ];
    }
}
