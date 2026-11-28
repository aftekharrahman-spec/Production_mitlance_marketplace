<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $delta
 * @property int $balance_after
 * @property string $type
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property int|null $amount_cents
 * @property int|null $actor_id
 * @property string $description
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read User|null $actor
 */
class BidcoinTransaction extends Model
{
    protected $fillable = [
        'user_id',
        'delta',
        'balance_after',
        'type',
        'reference_type',
        'reference_id',
        'amount_cents',
        'actor_id',
        'description',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delta' => 'integer',
            'balance_after' => 'integer',
            'reference_id' => 'integer',
            'amount_cents' => 'integer',
            'meta' => 'array',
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
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
