<?php

namespace App\Models;

use App\Enums\SupportChatStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $chat_number
 * @property int $user_id
 * @property int|null $assigned_agent_id
 * @property SupportChatStatus $status
 * @property string|null $subject
 * @property string|null $page_context
 * @property CarbonImmutable|null $last_message_at
 * @property CarbonImmutable|null $closed_at
 */
class SupportChat extends Model
{
    protected $fillable = [
        'chat_number',
        'user_id',
        'assigned_agent_id',
        'status',
        'subject',
        'page_context',
        'last_message_at',
        'closed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SupportChatStatus::class,
            'last_message_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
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
    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_agent_id');
    }

    /**
     * @return HasMany<SupportChatMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportChatMessage::class)->orderBy('id');
    }

    /**
     * @return HasOne<SupportChatMessage, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(SupportChatMessage::class)->latestOfMany();
    }
}
