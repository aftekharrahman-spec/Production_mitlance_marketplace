<?php

namespace App\Notifications;

use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Services\Mail\DynamicMailConfigurator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MarketplaceAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  'messages'|'orders'|'offers'|'announcements'  $category
     * @param  array<string, mixed>  $meta
     * @param  list<class-string|string>|null  $forcedChannels
     */
    public function __construct(
        public readonly string $category,
        public readonly string $title,
        public readonly string $body,
        public readonly string $actionUrl,
        public readonly string $actionLabel = 'Open in Mitlance',
        public readonly array $meta = [],
        public readonly ?array $forcedChannels = null,
    ) {}

    /**
     * @return list<class-string|string>
     */
    public function via(object $notifiable): array
    {
        if ($this->forcedChannels !== null) {
            return $this->forcedChannels;
        }

        if (! $notifiable instanceof User) {
            return ['database'];
        }

        $prefs = $notifiable->notificationPreferences();
        $channels = [];

        if ($prefs["in_app_{$this->category}"]) {
            $channels[] = 'database';
        }

        if ($prefs["email_{$this->category}"] && app(DynamicMailConfigurator::class)->isEmailCategoryAllowed($this->category)) {
            $channels[] = 'mail';
        }

        $pushSettings = PlatformSetting::pushSettings();
        $globalPushCategoryAllowed = $pushSettings['push_categories'][$this->category];

        if (
            $pushSettings['enabled']
            && $globalPushCategoryAllowed
            && $prefs["push_{$this->category}"]
            && $pushSettings['vapid_public_key'] !== null
            && $notifiable->pushSubscriptions()->active()->exists()
        ) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $notifiable instanceof User ? $notifiable->name : 'there';

        return (new MailMessage)
            ->subject("Mitlance — {$this->title}")
            ->greeting("Hi {$name},")
            ->line($this->body)
            ->action($this->actionLabel, url($this->actionUrl));
    }

    /**
     * @return array<string, mixed>
     */
    public function toWebPush(object $notifiable): array
    {
        $pushSettings = PlatformSetting::pushSettings();

        return [
            'title' => $this->title,
            'body' => $this->body,
            'url' => url($this->actionUrl),
            'tag' => "hirely-{$this->category}",
            'icon' => $pushSettings['default_icon_url'],
            'badge' => $pushSettings['default_badge_url'],
            'urgency' => $pushSettings['default_urgency'],
            'meta' => $this->meta,
        ];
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
