<?php

namespace App\Services;

use App\Models\PhoneVerification;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class SmsVerificationService
{
    public const MAX_ATTEMPTS = 5;

    public const TTL_MINUTES = 10;

    /**
     * Issue a 6-digit OTP and dispatch via configured SMS provider (logged in local/testing).
     *
     * @return array{verification: PhoneVerification, dev_code: string|null}
     */
    public function sendOtp(User $user, string $dialCode, string $phoneNumber): array
    {
        $normalizedPhone = preg_replace('/[^\d]/', '', $phoneNumber) ?? $phoneNumber;
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // Invalidate previous pending OTPs for this user.
        $user->phoneVerifications()->whereNull('verified_at')->delete();

        $verification = $user->phoneVerifications()->create([
            'country_dial_code' => $dialCode,
            'phone_number' => $normalizedPhone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'attempts' => 0,
        ]);

        Log::info('Mitlance SMS OTP issued', [
            'user_id' => $user->id,
            'phone' => "{$dialCode}{$normalizedPhone}",
            'code' => app()->isProduction() ? '[REDACTED]' : $code,
        ]);

        return [
            'verification' => $verification,
            'dev_code' => app()->isLocal() ? $code : null,
        ];
    }

    /**
     * @throws ValidationException
     */
    public function verifyOtp(User $user, string $code): PhoneVerification
    {
        $verification = $user->phoneVerifications()
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $verification) {
            throw ValidationException::withMessages([
                'code' => __('No active verification code found. Please request a new code.'),
            ]);
        }

        if ($verification->isExpired()) {
            throw ValidationException::withMessages([
                'code' => __('This verification code has expired. Please request a new one.'),
            ]);
        }

        if ($verification->attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages([
                'code' => __('Too many failed attempts. Please request a new verification code.'),
            ]);
        }

        if (! Hash::check(trim($code), $verification->code_hash)) {
            $verification->increment('attempts');

            throw ValidationException::withMessages([
                'code' => __('Invalid verification code.'),
            ]);
        }

        $verification->forceFill(['verified_at' => now()])->save();

        return $verification;
    }
}
