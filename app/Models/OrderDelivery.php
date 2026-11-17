<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property int $seller_id
 * @property int $version
 * @property string $message
 * @property array<int, array{disk: string, path: string, original_name: string, mime_type: string, size_bytes: int}>|null $files
 * @property bool $is_final
 */
class OrderDelivery extends Model
{
    protected $fillable = [
        'order_id',
        'seller_id',
        'version',
        'message',
        'files',
        'is_final',
    ];

    protected $attributes = [
        'is_final' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'files' => 'array',
            'is_final' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }
}
