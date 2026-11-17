<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

/**
 * @property int $id
 * @property int $user_id
 * @property string $endpoint
 * @property string $endpoint_hash
 * @property string $public_key
 * @property string $auth_token_encrypted
 * @property string $content_encoding
 * @property string|null $device_label
 * @property string|null $browser_name
 * @property string|null $user_agent
 * @property bool $is_active
 * @property int $failure_count
 * @property string|null $last_error
 * @property CarbonImmutable|null $last_pushed_at
 * @property-read User $user
 */
class PushSubscription extends Model
{
    protected $fillable = [
        'user_id',
        'endpoint',
        'endpoint_hash',
        'public_key',
        'auth_token_encrypted',
        'content_encoding',
        'device_label',
        'browser_name',
        'user_agent',
        'is_active',
        'failure_count',
        'last_error',
        'last_pushed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'failure_count' => 'integer',
            'last_pushed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decryptedAuthToken(): string
    {
        return Crypt::decryptString($this->auth_token_encrypted);
    }

    public static function hashEndpoint(string $endpoint): string
    {
        return hash('sha256', trim($endpoint));
    }
}
