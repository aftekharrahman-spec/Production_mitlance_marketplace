<?php

namespace App\Models;

use App\Enums\MessageType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $conversation_id
 * @property int $sender_id
 * @property MessageType $type
 * @property string|null $body
 * @property array<int, array{disk: string, path: string, original_name: string, mime_type: string, size_bytes: int}>|null $attachments
 * @property int|null $custom_offer_id
 * @property bool $is_flagged
 * @property array<int, string>|null $flag_reasons
 * @property CarbonImmutable|null $flagged_reviewed_at
 * @property int|null $flagged_reviewed_by
 * @property string|null $flag_resolution
 * @property CarbonImmutable|null $created_at
 */
class Message extends Model
{
    protected $fillable = [
        'conversation_id',
        'sender_id',
        'type',
        'body',
        'attachments',
        'custom_offer_id',
        'is_flagged',
        'flag_reasons',
        'flagged_reviewed_at',
        'flagged_reviewed_by',
        'flag_resolution',
    ];

    protected $attributes = [
        'type' => MessageType::Text->value,
        'is_flagged' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MessageType::class,
            'attachments' => 'array',
            'is_flagged' => 'boolean',
            'flag_reasons' => 'array',
            'flagged_reviewed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * @return BelongsTo<CustomOffer, $this>
     */
    public function customOffer(): BelongsTo
    {
        return $this->belongsTo(CustomOffer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'flagged_reviewed_by');
    }
}
