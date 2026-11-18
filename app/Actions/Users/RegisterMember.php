<?php

namespace App\Actions\Users;

use App\Enums\AccountMode;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Currency;
use App\Models\PlatformSetting;
use App\Models\RegistrationEvent;
use App\Models\SellerProfile;
use App\Models\User;
use App\Rules\Username;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RegisterMember
{
    /**
     * Create a marketplace member. Every member can buy; choosing "sell" also grants the seller role.
     * Supports referral Connects bonuses, localization, Google SSO attribution, and signup telemetry.
     *
     * @param  array{
     *     name: string,
     *     username: string,
     *     email: string,
     *     password: string,
     *     avatar_path?: string|null,
     *     country_code?: string|null,
     *     timezone?: string|null,
     *     currency?: string|null,
     *     google_id?: string|null,
     *     auth_provider?: string|null,
     *     referral_code?: string|null,
     *     terms_accepted?: bool,
     *     signup_ip?: string|null,
     *     user_agent?: string|null,
     *     registration_source?: string|null,
     *     auto_verify?: bool
     * }  $attributes
     */
    public function handle(array $attributes, AccountMode $intent = AccountMode::Buyer): User
    {
        return DB::transaction(function () use ($attributes, $intent): User {
            $connectsRules = PlatformSetting::connectsRules();
            $authSettings = PlatformSetting::authSettings();

            $rawCountry = trim((string) ($attributes['country_code'] ?? ''));
            $countryCode = preg_match('/^[A-Za-z]{2}$/', $rawCountry)
                ? strtoupper($rawCountry)
                : null;

            $rawTimezone = trim((string) ($attributes['timezone'] ?? ''));
            $timezone = $rawTimezone !== '' ? substr($rawTimezone, 0, 64) : 'UTC';

            $rawCurrency = trim((string) ($attributes['currency'] ?? ''));
            $requestedCurrency = $rawCurrency !== '' ? strtoupper($rawCurrency) : 'USD';

            $currency = Currency::query()->where('code', $requestedCurrency)->where('is_active', true)->exists()
                ? $requestedCurrency
                : 'USD';

            // Resolve optional referral code
            $referrer = null;
            $rawRefCode = strtoupper(trim((string) ($attributes['referral_code'] ?? '')));

            if ($authSettings['referral_program_enabled'] && $rawRefCode !== '') {
                $candidate = User::query()
                    ->where('referral_code', $rawRefCode)
                    ->where('status', UserStatus::Active->value)
                    ->first();

                if ($candidate && strtolower($candidate->email) !== strtolower($attributes['email'])) {
                    $referrer = $candidate;
                }
            }

            $welcomeConnects = max(0, (int) $connectsRules['welcome_grant']);
            $refereeBonus = $referrer ? max(0, (int) $authSettings['referral_referee_bonus_connects']) : 0;
            $referrerBonus = $referrer ? max(0, (int) $authSettings['referral_referrer_bonus_connects']) : 0;

            $user = User::create([
                'name' => trim($attributes['name']),
                'username' => strtolower(trim($attributes['username'])),
                'email' => strtolower(trim($attributes['email'])),
                'password' => $attributes['password'],
                'country_code' => $countryCode,
                'timezone' => $timezone,
                'currency' => $currency,
            ]);

            $roles = [Role::Buyer->value];
            if ($intent === AccountMode::Seller) {
                $roles[] = Role::Seller->value;
            }
            $user->assignRole($roles);

            $provider = (string) ($attributes['auth_provider'] ?? 'email');
            $rawGoogleId = trim((string) ($attributes['google_id'] ?? ''));
            $googleId = $rawGoogleId !== '' ? $rawGoogleId : null;

            $shouldAutoVerify = (bool) ($attributes['auto_verify'] ?? false)
                || $provider === 'google'
                || ! PlatformSetting::shouldVerifyEmailOnRegistration();

            $source = (string) ($attributes['registration_source'] ?? ($referrer ? 'referral' : ($provider === 'google' ? 'google_oauth' : 'web')));

            $updates = [
                'active_mode' => $intent,
                'connects_balance' => $welcomeConnects + $refereeBonus,
                'avatar_path' => isset($attributes['avatar_path']) && trim((string) $attributes['avatar_path']) !== ''
                    ? trim((string) $attributes['avatar_path'])
                    : null,
                'google_id' => $googleId,
                'auth_provider' => $provider,
                'referral_code' => $this->generateUniqueReferralCode(),
                'referred_by_user_id' => $referrer?->id,
                'terms_accepted_at' => ($attributes['terms_accepted'] ?? true) ? now() : null,
                'signup_ip' => $attributes['signup_ip'] ?? null,
                'registration_source' => substr($source, 0, 32),
            ];

            if ($shouldAutoVerify) {
                $updates['email_verified_at'] = now();
            }

            $user->forceFill($updates)->save();

            if ($referrer && $referrerBonus > 0) {
                $referrer->increment('connects_balance', $referrerBonus);
            }

            if ($intent === AccountMode::Seller) {
                SellerProfile::query()->create([
                    'user_id' => $user->id,
                    'display_name' => $user->name,
                ]);
            }

            $rawUserAgent = (string) ($attributes['user_agent'] ?? '');

            RegistrationEvent::query()->create([
                'user_id' => $user->id,
                'email' => $user->email,
                'username' => $user->username,
                'intent' => $intent->value,
                'provider' => $provider,
                'country_code' => $countryCode,
                'referred_by_user_id' => $referrer?->id,
                'status' => 'completed',
                'ip_address' => $attributes['signup_ip'] ?? null,
                'user_agent' => $rawUserAgent !== '' ? substr($rawUserAgent, 0, 250) : null,
                'created_at' => now(),
            ]);

            return $user;
        });
    }

    /**
     * Sanitize any string into a valid Mitlance username base (lowercase alphanumeric + underscores, starts with letter).
     */
    public static function sanitizeUsernameBase(string $raw): string
    {
        $clean = strtolower((string) preg_replace('/[^a-zA-Z0-9_]/', '_', $raw));
        $clean = preg_replace('/_+/', '_', $clean) ?? '';
        $clean = trim($clean, '_');

        if ($clean === '' || ! preg_match('/^[a-z]/', $clean)) {
            $clean = 'user_'.$clean;
        }

        while (strlen($clean) < 4) {
            $clean .= '_pro';
        }

        return substr($clean, 0, 24);
    }

    public static function isUsernameAvailable(string $candidate): bool
    {
        if (! preg_match('/^[a-z][a-z0-9_]{3,29}$/', $candidate)) {
            return false;
        }

        if (in_array($candidate, Username::RESERVED, true)) {
            return false;
        }

        return ! User::query()->where('username', $candidate)->exists();
    }

    /**
     * Suggest available handles matching a display name or preferred handle.
     *
     * @return list<string>
     */
    public static function suggestUsernames(string $seed, int $limit = 4): array
    {
        $base = self::sanitizeUsernameBase($seed);
        $suffixes = ['', '_studio', '_pro', '_dev', '_work', '_hq', '_official', '_2026'];

        $suggestions = [];

        foreach ($suffixes as $suffix) {
            $candidate = substr($base, 0, 30 - strlen($suffix)).$suffix;
            if (self::isUsernameAvailable($candidate) && ! in_array($candidate, $suggestions, true)) {
                $suggestions[] = $candidate;
            }
            if (count($suggestions) >= $limit) {
                return $suggestions;
            }
        }

        for ($i = 1; $i <= 20; $i++) {
            $numSuffix = (string) random_int(10, 999);
            $candidate = substr($base, 0, 30 - strlen($numSuffix) - 1).'_'.$numSuffix;
            if (self::isUsernameAvailable($candidate) && ! in_array($candidate, $suggestions, true)) {
                $suggestions[] = $candidate;
            }
            if (count($suggestions) >= $limit) {
                break;
            }
        }

        return $suggestions;
    }

    public static function generateUniqueUsername(string $seed): string
    {
        $suggestions = self::suggestUsernames($seed, 1);

        return $suggestions[0] ?? 'member_'.strtolower(Str::random(6));
    }

    private function generateUniqueReferralCode(): string
    {
        do {
            $code = 'MIT-'.strtoupper(Str::random(6));
        } while (User::query()->where('referral_code', $code)->exists());

        return $code;
    }
}
