<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MarketplaceAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  'messages'|'orders'|'offers'  $category
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $category,
        public readonly string $title,
        public readonly string $body,
        public readonly string $actionUrl,
        public readonly string $actionLabel = 'Open in Hirely',
        public readonly array $meta = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return ['database'];
        }

        $prefs = $notifiable->notificationPreferences();
        $channels = [];

        if ($prefs["in_app_{$this->category}"]) {
            $channels[] = 'database';
        }

        if ($prefs["email_{$this->category}"]) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $notifiable instanceof User ? $notifiable->name : 'there';

        return (new MailMessage)
            ->subject("Hirely — {$this->title}")
            ->greeting("Hi {$name},")
            ->line($this->body)
            ->action($this->actionLabel, url($this->actionUrl));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => $this->category,
            'title' => $this->title,
            'body' => $this->body,
            'action_url' => $this->actionUrl,
            'action_label' => $this->actionLabel,
            'meta' => $this->meta,
        ];
    }
}
