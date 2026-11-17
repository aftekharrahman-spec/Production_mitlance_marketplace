<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string|null $account_code
 * @property string $owner_type
 * @property string $currency
 */
class Wallet extends Model
{
    public const SYSTEM_CLEARING = 'gateway_clearing';

    public const SYSTEM_ESCROW = 'platform_escrow';

    public const SYSTEM_REVENUE = 'platform_revenue';

    public const SYSTEM_PAYOUTS = 'platform_payouts';

    protected $fillable = [
        'user_id',
        'account_code',
        'owner_type',
        'currency',
    ];

    protected $attributes = [
        'owner_type' => 'user',
        'currency' => 'USD',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }
}
