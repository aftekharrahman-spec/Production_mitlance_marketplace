<?php

namespace App\Models;

use App\Enums\KycDocumentType;
use App\Enums\KycStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property KycDocumentType $document_type
 * @property string $document_number_last4
 * @property string $document_number_encrypted
 * @property string $country_code
 * @property string $front_path
 * @property string|null $back_path
 * @property string $selfie_path
 * @property KycStatus $status
 * @property string|null $rejection_reason
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 */
class KycVerification extends Model
{
    protected $fillable = [
        'user_id',
        'document_type',
        'document_number_last4',
        'document_number_encrypted',
        'country_code',
        'front_path',
        'back_path',
        'selfie_path',
    ];

    protected $hidden = ['document_number_encrypted', 'front_path', 'back_path', 'selfie_path'];

    protected $attributes = ['status' => 'pending'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => KycDocumentType::class,
            'document_number_encrypted' => 'encrypted',
            'status' => KycStatus::class,
            'reviewed_at' => 'datetime',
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
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
