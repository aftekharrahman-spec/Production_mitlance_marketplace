<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Users\RegisterMember;
use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Rules\Username;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UsernameAvailabilityController extends Controller
{
    public function checkUsername(Request $request): JsonResponse
    {
        $raw = strtolower(trim((string) $request->query('username', '')));
        $nameSeed = trim((string) $request->query('name', ''));

        if ($raw === '' && $nameSeed === '') {
            return response()->json([
                'valid' => false,
                'available' => false,
                'message' => __('Enter a username to check availability.'),
                'suggestions' => [],
            ]);
        }

        if ($raw === '') {
            return response()->json([
                'valid' => true,
                'available' => false,
                'message' => '',
                'suggestions' => RegisterMember::suggestUsernames($nameSeed, 4),
            ]);
        }

        if (! preg_match('/^[a-z][a-z0-9_]{3,29}$/', $raw)) {
            return response()->json([
                'valid' => false,
                'available' => false,
                'message' => __('Use 4–30 lowercase letters, numbers, or underscores starting with a letter.'),
                'suggestions' => RegisterMember::suggestUsernames($nameSeed !== '' ? $nameSeed : $raw, 4),
            ]);
        }

        if (in_array($raw, Username::RESERVED, true)) {
            return response()->json([
                'valid' => false,
                'available' => false,
                'message' => __('":name" is a reserved platform handle.', ['name' => $raw]),
                'suggestions' => RegisterMember::suggestUsernames($nameSeed !== '' ? $nameSeed : $raw, 4),
            ]);
        }

        $exists = User::query()->where('username', $raw)->exists();

        return response()->json([
            'valid' => true,
            'available' => ! $exists,
            'message' => $exists
                ? __('@:name is already taken. Pick one below or try another.', ['name' => $raw])
                : __('@:name is available!', ['name' => $raw]),
            'suggestions' => $exists ? RegisterMember::suggestUsernames($raw, 4) : [],
        ]);
    }

    public function checkReferral(Request $request): JsonResponse
    {
        $authSettings = PlatformSetting::authSettings();
        $code = strtoupper(trim((string) $request->query('code', '')));

        if (! $authSettings['referral_program_enabled'] || $code === '') {
            return response()->json(['valid' => false]);
        }

        $referrer = User::query()->where('referral_code', $code)->first(['id', 'name', 'username']);

        if (! $referrer) {
            return response()->json([
                'valid' => false,
                'message' => __('Referral code not found.'),
            ]);
        }

        return response()->json([
            'valid' => true,
            'referrer_name' => $referrer->name,
            'bonus_connects' => $authSettings['referral_referee_bonus_connects'],
            'message' => __('Invited by :name (+:bonus bonus Connects on signup!)', [
                'name' => $referrer->name,
                'bonus' => $authSettings['referral_referee_bonus_connects'],
            ]),
        ]);
    }
}
