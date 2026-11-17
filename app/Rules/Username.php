<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Public handle used in profile & gig URLs: /{username}/{gig-slug}.
 */
class Username implements ValidationRule
{
    /**
     * Handles that would collide with application routes or impersonate the platform.
     */
    public const RESERVED = [
        'admin', 'administrator', 'support', 'help', 'api', 'dashboard', 'settings', 'login', 'logout',
        'register', 'account', 'billing', 'checkout', 'orders', 'messages', 'inbox', 'notifications',
        'categories', 'category', 'search', 'gigs', 'jobs', 'seller', 'sellers', 'buyer', 'buyers',
        'staff', 'system', 'root', 'hirely', 'mitlance', 'official', 'moderator', 'security', 'become-a-seller',
        'about', 'terms', 'privacy', 'blog', 'careers', 'press', 'status', 'up',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^[a-z][a-z0-9_]{3,29}$/', $value)) {
            $fail(__('Username must be 4–30 characters, start with a letter, and contain only lowercase letters, numbers and underscores.'));

            return;
        }

        if (in_array($value, self::RESERVED, true)) {
            $fail(__('This username is reserved.'));
        }
    }
}
