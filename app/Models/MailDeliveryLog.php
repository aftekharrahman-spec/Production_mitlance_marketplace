<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $mailer
 * @property string $recipient_email
 * @property string $subject
 * @property string $category
 * @property string $status
 * @property int|null $latency_ms
 * @property string|null $error_message
 * @property array<string, mixed>|null $meta
 */
class MailDeliveryLog extends Model
{
    protected $fillable = [
        'mailer',
        'recipient_email',
        'subject',
        'category',
        'status',
        'latency_ms',
        'error_message',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latency_ms' => 'integer',
            'meta' => 'array',
        ];
    }
}
