<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Users\RegisterMember;
use App\Enums\AccountMode;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\RegistrationEvent;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $authSettings = PlatformSetting::authSettings();
        $clientSecret = PlatformSetting::decryptedGoogleClientSecret();

        if (! $authSettings['google_oauth_enabled'] || ! $authSettings['google_client_id'] || ! $clientSecret) {
            return back(fallback: route('register'))->with('error', __('Google Sign-In is not enabled yet. Admin must add Google Client ID & Secret in Admin → Settings → Registration & Google OAuth.'));
        }

        $state = Str::random(40);
        $intent = $request->query('intent') === AccountMode::Seller->value
            ? AccountMode::Seller->value
            : AccountMode::Buyer->value;

        $referralCode = is_string($request->query('ref')) && trim($request->query('ref')) !== ''
            ? strtoupper(trim($request->query('ref')))
            : null;

        $request->session()->put('google_oauth_state', $state);
        $request->session()->put('google_oauth_intent', $intent);
        if ($referralCode !== null) {
            $request->session()->put('google_oauth_referral', $referralCode);
        }

        $query = http_build_query([
            'client_id' => $authSettings['google_client_id'],
            'redirect_uri' => route('auth.google.callback'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'access_type' => 'online',
            'prompt' => 'select_account',
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function callback(Request $request, RegisterMember $registerMember): RedirectResponse
    {
        $expectedState = (string) $request->session()->pull('google_oauth_state', '');
        $providedState = (string) $request->query('state', '');
        $intentValue = (string) $request->session()->pull('google_oauth_intent', AccountMode::Buyer->value);
        $referralCode = $request->session()->pull('google_oauth_referral');

        if ($expectedState === '' || $providedState === '' || ! hash_equals($expectedState, $providedState)) {
            return to_route('login')->with('error', __('Google Sign-In session expired or state mismatch. Please try again.'));
        }

        if ($request->filled('error')) {
            return to_route('login')->with('error', __('Google Sign-In was cancelled.'));
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return to_route('login')->with('error', __('Missing Google authorization code.'));
        }

        $authSettings = PlatformSetting::authSettings();
        $clientId = $authSettings['google_client_id'];
        $clientSecret = PlatformSetting::decryptedGoogleClientSecret();

        if (! $authSettings['google_oauth_enabled'] || ! $clientId || ! $clientSecret) {
            return to_route('login')->with('error', __('Google Sign-In is currently disabled.'));
        }

        try {
            $tokenResponse = Http::asForm()
                ->timeout(12)
                ->post('https://oauth2.googleapis.com/token', [
                    'code' => $code,
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'redirect_uri' => route('auth.google.callback'),
                    'grant_type' => 'authorization_code',
                ]);

            if (! $tokenResponse->successful()) {
                return to_route('login')->with('error', __('Unable to exchange Google authorization code.'));
            }

            /** @var array<string, mixed> $tokenData */
            $tokenData = $tokenResponse->json();
            $accessToken = is_string($tokenData['access_token'] ?? null) ? $tokenData['access_token'] : '';

            if ($accessToken === '') {
                return to_route('login')->with('error', __('Invalid Google token response.'));
            }

            $userResponse = Http::withToken($accessToken)
                ->timeout(10)
                ->get('https://www.googleapis.com/oauth2/v3/userinfo');

            if (! $userResponse->successful()) {
                return to_route('login')->with('error', __('Could not fetch your Google profile information.'));
            }

            /** @var array<string, mixed> $profile */
            $profile = $userResponse->json();
        } catch (Throwable) {
            return to_route('login')->with('error', __('Network error communicating with Google OAuth service.'));
        }

        $googleId = is_string($profile['sub'] ?? null) ? trim($profile['sub']) : '';
        $email = is_string($profile['email'] ?? null) ? strtolower(trim($profile['email'])) : '';
        $name = is_string($profile['name'] ?? null) && trim($profile['name']) !== ''
            ? trim($profile['name'])
            : (explode('@', $email)[0] ?: 'Mitlance Member');
        $emailVerified = (bool) ($profile['email_verified'] ?? false);
        $pictureUrl = is_string($profile['picture'] ?? null) && str_starts_with($profile['picture'], 'https://')
            ? substr($profile['picture'], 0, 255)
            : null;

        if ($googleId === '' || $email === '' || ! $emailVerified) {
            return to_route('login')->with('error', __('Your Google account must have a verified primary email address.'));
        }

        // 1. Existing user match by Google ID or verified email
        $existingUser = User::query()
            ->where('google_id', $googleId)
            ->orWhere('email', $email)
            ->first();

        if ($existingUser) {
            if ($existingUser->status !== UserStatus::Active) {
                return to_route('login')->with('error', __('This account is currently suspended or inactive. Contact support.'));
            }

            $existingUser->forceFill([
                'google_id' => $googleId,
                'email_verified_at' => $existingUser->email_verified_at ?? now(),
                'avatar_path' => $existingUser->avatar_path ?? $pictureUrl,
            ])->save();

            Auth::login($existingUser, remember: true);
            $request->session()->regenerate();

            return redirect()->intended(route($existingUser->homeRoute(), absolute: false));
        }

        // 2. New registration governance check
        $siteSettings = PlatformSetting::siteSettings();
        if (! $siteSettings['allow_new_registrations']) {
            RegistrationEvent::query()->create([
                'email' => $email,
                'intent' => $intentValue,
                'provider' => 'google',
                'status' => 'blocked_disabled',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 250),
                'created_at' => now(),
            ]);

            return to_route('register')->with('error', __('New user registrations are currently paused by platform administrators.'));
        }

        if (PlatformSetting::isEmailDomainBlocked($email)) {
            RegistrationEvent::query()->create([
                'email' => $email,
                'intent' => $intentValue,
                'provider' => 'google',
                'status' => 'blocked_domain',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 250),
                'created_at' => now(),
            ]);

            return to_route('register')->with('error', __('That email domain is not permitted on Mitlance.'));
        }

        $username = RegisterMember::generateUniqueUsername($name !== '' ? $name : explode('@', $email)[0]);
        $intent = AccountMode::tryFrom($intentValue) ?? AccountMode::Buyer;

        $user = $registerMember->handle(
            attributes: [
                'name' => substr($name, 0, 100),
                'username' => $username,
                'email' => $email,
                'password' => Str::random(32),
                'avatar_path' => $pictureUrl,
                'country_code' => $authSettings['default_country_code'],
                'google_id' => $googleId,
                'auth_provider' => 'google',
                'referral_code' => is_string($referralCode) ? $referralCode : null,
                'terms_accepted' => true,
                'signup_ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'registration_source' => 'google_oauth',
                'auto_verify' => true,
            ],
            intent: $intent,
        );

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route($user->homeRoute(), absolute: false));
    }
}
