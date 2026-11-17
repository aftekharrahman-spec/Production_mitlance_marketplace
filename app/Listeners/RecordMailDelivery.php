<?php

namespace App\Listeners;

use App\Services\Mail\DynamicMailConfigurator;
use Illuminate\Mail\Events\MessageSent;
use Symfony\Component\Mime\Address;

class RecordMailDelivery
{
    public function __construct(
        private readonly DynamicMailConfigurator $configurator,
    ) {}

    public function handle(MessageSent $event): void
    {
        $headers = $event->message->getHeaders();
        if ($headers->has('X-Hirely-Skip-Auto-Log')) {
            return;
        }

        $recipients = array_map(
            fn (Address $address) => $address->getAddress(),
            $event->message->getTo(),
        );

        $subject = (string) ($event->message->getSubject() ?? 'Marketplace Notification');
        $mailer = (string) config('mail.default', 'log');
        $category = $this->inferCategory($subject);

        foreach ($recipients as $email) {
            $this->configurator->recordLog(
                mailer: $mailer,
                recipientEmail: $email,
                subject: $subject,
                category: $category,
                status: 'sent',
            );
        }
    }

    private function inferCategory(string $subject): string
    {
        $lower = strtolower($subject);

        return match (true) {
            str_contains($lower, 'verify') || str_contains($lower, 'password') => 'auth',
            str_contains($lower, 'order') || str_contains($lower, 'escrow') || str_contains($lower, 'milestone') => 'orders',
            str_contains($lower, 'offer') => 'offers',
            str_contains($lower, 'message') => 'messages',
            default => 'system',
        };
    }
}
