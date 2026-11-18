<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $email
 * @property string|null $username
 * @property string $intent
 * @property string $provider
 * @property string|null $country_code
 * @property int|null $referred_by_user_id
 * @property string $status
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class RegistrationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'email',
        'username',
        'intent',
        'provider',
        'country_code',
        'referred_by_user_id',
        'status',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'referred_by_user_id' => 'integer',
            'created_at' => 'datetime',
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
