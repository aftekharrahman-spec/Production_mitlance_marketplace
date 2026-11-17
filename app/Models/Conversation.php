<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $participant_one_id
 * @property int $participant_two_id
 * @property int|null $context_gig_id
 * @property int|null $last_message_id
 * @property CarbonImmutable|null $last_message_at
 */
class Conversation extends Model
{
    protected $fillable = [
        'participant_one_id',
        'participant_two_id',
        'context_gig_id',
        'last_message_id',
        'last_message_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_message_at' => 'immutable_datetime',
        ];
    }

    /**
     * Find or create the single canonical 1:1 thread between two users.
     */
    public static function forPair(int $userAId, int $userBId, ?int $contextGigId = null): self
    {
        $one = min($userAId, $userBId);
        $two = max($userAId, $userBId);

        return DB::transaction(function () use ($one, $two, $contextGigId) {
            /** @var self $conversation */
            $conversation = self::query()->firstOrCreate(
                ['participant_one_id' => $one, 'participant_two_id' => $two],
                ['context_gig_id' => $contextGigId],
            );

            if ($contextGigId !== null && $conversation->context_gig_id !== $contextGigId) {
                $conversation->forceFill(['context_gig_id' => $contextGigId])->save();
            }

            foreach ([$one, $two] as $uid) {
                ConversationParticipant::query()->firstOrCreate([
                    'conversation_id' => $conversation->id,
                    'user_id' => $uid,
                ]);
            }

            return $conversation;
        });
    }

    public function includesUser(int $userId): bool
    {
        return $this->participant_one_id === $userId || $this->participant_two_id === $userId;
    }

    public function otherParticipantId(int $userId): int
    {
        return $this->participant_one_id === $userId ? $this->participant_two_id : $this->participant_one_id;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function participantOne(): BelongsTo
    {
        return $this->belongsTo(User::class, 'participant_one_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function participantTwo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'participant_two_id');
    }

    /**
     * @return BelongsTo<Gig, $this>
     */
    public function contextGig(): BelongsTo
    {
        return $this->belongsTo(Gig::class, 'context_gig_id');
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function latestMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'last_message_id');
    }

    /**
     * @return HasMany<ConversationParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    /**
     * @return HasMany<CustomOffer, $this>
     */
    public function customOffers(): HasMany
    {
        return $this->hasMany(CustomOffer::class)->latest('id');
    }
}
