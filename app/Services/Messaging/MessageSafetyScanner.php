<?php

namespace App\Services\Messaging;

class MessageSafetyScanner
{
    /**
     * Inspect chat message copy for potential off-platform circumvention signals.
     *
     * @return array{is_flagged: bool, reasons: list<string>}
     */
    public function scan(?string $body): array
    {
        if ($body === null || trim($body) === '') {
            return ['is_flagged' => false, 'reasons' => []];
        }

        $text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $reasons = [];

        if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text)) {
            $reasons[] = 'Email address shared';
        }

        if (preg_match('/(?:\+?\d[\s().-]*){8,}/', $text)) {
            $reasons[] = 'Phone number detected';
        }

        if (preg_match('/\b(whatsapp|telegram|signal|skype|wechat|viber|discord)\b/i', $text)) {
            $reasons[] = 'External messaging app mentioned';
        }

        if (preg_match('/\b(paypal|venmo|zelle|cashapp|payoneer|wise|western\s+union|bkash|nagad|pay\s+outside|direct\s+transfer|crypto\s+wallet)\b/i', $text)) {
            $reasons[] = 'Off-platform payment term detected';
        }

        return [
            'is_flagged' => $reasons !== [],
            'reasons' => $reasons,
        ];
    }
}
