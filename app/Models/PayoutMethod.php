<?php

namespace App\Models;

use App\Enums\PayoutMethodType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property PayoutMethodType $type
 * @property string $label
 * @property string $currency
 * @property string $masked_account
 * @property array<string, mixed> $details_encrypted
 * @property bool $is_default
 * @property bool $is_verified
 */
class PayoutMethod extends Model
{
    protected $fillable = [
        'user_id',
        'type',
        'label',
        'currency',
        'masked_account',
        'details_encrypted',
        'is_default',
    ];

    protected $hidden = ['details_encrypted'];

    protected $attributes = [
        'currency' => 'USD',
        'is_default' => false,
        'is_verified' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PayoutMethodType::class,
            'details_encrypted' => 'encrypted:array',
            'is_default' => 'boolean',
            'is_verified' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
