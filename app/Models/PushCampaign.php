<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $created_by
 * @property string $title
 * @property string $body
 * @property string $action_url
 * @property string|null $icon_url
 * @property string $audience_type
 * @property array<string, mixed>|null $audience_filter
 * @property array{push: bool, in_app: bool, email: bool} $channels
 * @property string $urgency
 * @property string $status
 * @property CarbonImmutable|null $scheduled_at
 * @property CarbonImmutable|null $sent_at
 * @property int $target_count
 * @property int $delivered_count
 * @property int $failed_count
 * @property int $in_app_count
 * @property int $email_count
 * @property-read User|null $creator
 */
class PushCampaign extends Model
{
    protected $fillable = [
        'created_by',
        'title',
        'body',
        'action_url',
        'icon_url',
        'audience_type',
        'audience_filter',
        'channels',
        'urgency',
        'status',
        'scheduled_at',
        'sent_at',
        'target_count',
        'delivered_count',
        'failed_count',
        'in_app_count',
        'email_count',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience_filter' => 'array',
            'channels' => 'array',
            'scheduled_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'target_count' => 'integer',
            'delivered_count' => 'integer',
            'failed_count' => 'integer',
            'in_app_count' => 'integer',
            'email_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
