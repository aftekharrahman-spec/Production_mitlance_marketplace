<?php

namespace App\Models;

use App\Enums\GigPackageTier;
use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $order_number
 * @property int $buyer_id
 * @property int $seller_id
 * @property int $gig_id
 * @property GigPackageTier $package_tier
 * @property string $gig_title
 * @property string $package_name
 * @property string $package_description
 * @property int $unit_price_cents
 * @property int $extras_cents
 * @property int $subtotal_cents
 * @property int $buyer_fee_cents
 * @property int $seller_commission_cents
 * @property int $seller_net_cents
 * @property int $total_cents
 * @property string $currency
 * @property int $delivery_days
 * @property int $extra_days
 * @property int|null $revisions_allowed
 * @property int $revisions_used
 * @property array<int, array{id: int, title: string, price_cents: int, extra_days: int}>|null $extras_snapshot
 * @property array<int, array{id: int, question: string, type: string, options: array<int, string>|null, allow_multiple: bool, is_required: bool}>|null $requirements_snapshot
 * @property OrderStatus $status
 * @property bool $is_late
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $requirements_submitted_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $due_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $auto_complete_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancellation_reason
 */
class Order extends Model
{
    protected $fillable = [
        'order_number',
        'buyer_id',
        'seller_id',
        'gig_id',
        'package_tier',
        'gig_title',
        'package_name',
        'package_description',
        'unit_price_cents',
        'extras_cents',
        'subtotal_cents',
        'buyer_fee_cents',
        'seller_commission_cents',
        'seller_net_cents',
        'total_cents',
        'currency',
        'delivery_days',
        'extra_days',
        'revisions_allowed',
        'revisions_used',
        'extras_snapshot',
        'requirements_snapshot',
        'status',
        'is_late',
        'paid_at',
        'requirements_submitted_at',
        'started_at',
        'due_at',
        'delivered_at',
        'auto_complete_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $attributes = [
        'extras_cents' => 0,
        'currency' => 'USD',
        'extra_days' => 0,
        'revisions_used' => 0,
        'status' => OrderStatus::PendingPayment->value,
        'is_late' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'package_tier' => GigPackageTier::class,
            'status' => OrderStatus::class,
            'unit_price_cents' => 'integer',
            'extras_cents' => 'integer',
            'subtotal_cents' => 'integer',
            'buyer_fee_cents' => 'integer',
            'seller_commission_cents' => 'integer',
            'seller_net_cents' => 'integer',
            'total_cents' => 'integer',
            'delivery_days' => 'integer',
            'extra_days' => 'integer',
            'revisions_allowed' => 'integer',
            'revisions_used' => 'integer',
            'extras_snapshot' => 'array',
            'requirements_snapshot' => 'array',
            'is_late' => 'boolean',
            'paid_at' => 'immutable_datetime',
            'requirements_submitted_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'auto_complete_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public static function generateOrderNumber(): string
    {
        do {
            $candidate = 'ORD-'.now()->format('Y').'-'.Str::upper(Str::random(6));
        } while (self::query()->where('order_number', $candidate)->exists());

        return $candidate;
    }

    public function hasRemainingRevisions(): bool
    {
        return $this->revisions_allowed === null || $this->revisions_used < $this->revisions_allowed;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function recordEvent(?int $actorId, string $type, string $summary, array $meta = []): OrderEvent
    {
        /** @var OrderEvent */
        return $this->events()->create([
            'actor_id' => $actorId,
            'type' => $type,
            'summary' => $summary,
            'meta' => $meta !== [] ? $meta : null,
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
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * @return BelongsTo<Gig, $this>
     */
    public function gig(): BelongsTo
    {
        return $this->belongsTo(Gig::class);
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    /**
     * @return HasMany<OrderRequirementAnswer, $this>
     */
    public function requirementAnswers(): HasMany
    {
        return $this->hasMany(OrderRequirementAnswer::class)->orderBy('id');
    }

    /**
     * @return HasMany<OrderDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(OrderDelivery::class)->orderByDesc('version');
    }

    /**
     * @return HasMany<OrderRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(OrderRevision::class)->latest('id');
    }

    /**
     * @return HasMany<OrderExtensionRequest, $this>
     */
    public function extensionRequests(): HasMany
    {
        return $this->hasMany(OrderExtensionRequest::class)->latest('id');
    }

    /**
     * @return HasMany<OrderCancellationRequest, $this>
     */
    public function cancellationRequests(): HasMany
    {
        return $this->hasMany(OrderCancellationRequest::class)->latest('id');
    }

    /**
     * @return HasMany<OrderEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class)->latest('id');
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
