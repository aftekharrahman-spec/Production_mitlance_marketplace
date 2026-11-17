<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Blocks contact info, external URLs, and off-platform solicitation handles in Gig copy.
 */
class NoContactInfo implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text)) {
            $fail(__('Please remove email addresses from your :attribute.', ['attribute' => $attribute]));

            return;
        }

        if (preg_match('/(?:https?:\/\/|www\.|[a-z0-9-]+\.(?:com|net|org|io|co|me|dev|app|gg|ly|info|biz)\b)/i', $text)) {
            $fail(__('External URLs and domain links are not allowed in your :attribute.', ['attribute' => $attribute]));

            return;
        }

        if (preg_match('/(?:\+?\d[\s().-]*){8,}/', $text)) {
            $fail(__('Phone numbers are not allowed in your :attribute.', ['attribute' => $attribute]));

            return;
        }

        if (preg_match('/\b(whatsapp|telegram|signal|skype|wechat|viber)\b/i', $text)) {
            $fail(__('Off-platform contact apps cannot be mentioned in your :attribute.', ['attribute' => $attribute]));
        }
    }
}
