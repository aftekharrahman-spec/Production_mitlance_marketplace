<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $dispute_id
 * @property int $user_id
 * @property string $author_role
 * @property bool $is_internal_note
 * @property string $body
 * @property array<int, array{disk: string, path: string, original_name: string, mime_type: string, size_bytes: int}>|null $attachments
 * @property CarbonImmutable|null $created_at
 */
class DisputeEvidence extends Model
{
    protected $table = 'dispute_evidence';

    protected $fillable = [
        'dispute_id',
        'user_id',
        'author_role',
        'is_internal_note',
        'body',
        'attachments',
    ];

    protected $attributes = [
        'is_internal_note' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_internal_note' => 'boolean',
            'attachments' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Dispute, $this>
     */
    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
