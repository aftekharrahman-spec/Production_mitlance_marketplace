<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $delta
 * @property int $balance_after
 * @property string $type
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property string $description
 * @property CarbonImmutable|null $created_at
 */
class ConnectsTransaction extends Model
{
    protected $fillable = [
        'user_id',
        'delta',
        'balance_after',
        'type',
        'reference_type',
        'reference_id',
        'description',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delta' => 'integer',
            'balance_after' => 'integer',
            'reference_id' => 'integer',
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
