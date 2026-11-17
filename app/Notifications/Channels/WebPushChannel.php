<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\Notifications\WebPushService;
use Illuminate\Notifications\Notification;

class WebPushChannel
{
    public function __construct(
        private readonly WebPushService $webPush,
    ) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toWebPush')) {
            return;
        }

        /** @var array<string, mixed> $payload */
        $payload = $notification->toWebPush($notifiable);
        if ($payload === []) {
            return;
        }

        $urgency = is_string($payload['urgency'] ?? null) ? $payload['urgency'] : null;

        $this->webPush->sendToUser($notifiable, $payload, $urgency);
    }
}
