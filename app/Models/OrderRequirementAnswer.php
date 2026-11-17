<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $gig_requirement_id
 * @property string $question
 * @property string $type
 * @property string|null $answer_text
 * @property array<int, string>|null $answer_json
 * @property string|null $file_disk
 * @property string|null $file_path
 * @property string|null $file_original_name
 * @property string|null $file_mime
 * @property int|null $file_size_bytes
 */
class OrderRequirementAnswer extends Model
{
    protected $fillable = [
        'order_id',
        'gig_requirement_id',
        'question',
        'type',
        'answer_text',
        'answer_json',
        'file_disk',
        'file_path',
        'file_original_name',
        'file_mime',
        'file_size_bytes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answer_json' => 'array',
            'file_size_bytes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
