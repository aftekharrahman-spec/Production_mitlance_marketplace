<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Users\RegisterMember;
use App\Enums\AccountMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Currency;
use App\Models\PlatformSetting;
use App\Models\RegistrationEvent;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(Request $request): Response
    {
        $siteSettings = PlatformSetting::siteSettings();
        $authSettings = PlatformSetting::safeAuthSettings();
        $connectsRules = PlatformSetting::connectsRules();

        $referralCode = is_string($request->query('ref')) && trim($request->query('ref')) !== ''
            ? strtoupper(trim($request->query('ref')))
            : '';

        $initialIntent = $request->query('intent') === AccountMode::Seller->value
            ? AccountMode::Seller->value
            : AccountMode::Buyer->value;

        return Inertia::render('auth/register', [
            'registrationsOpen' => $siteSettings['allow_new_registrations'],
            'googleOAuthEnabled' => $authSettings['google_oauth_ready'],
            'error' => $request->session()->get('error'),
            'referralProgramEnabled' => $authSettings['referral_program_enabled'],
            'referralBonusConnects' => $authSettings['referral_referee_bonus_connects'],
            'requireTermsAcceptance' => $authSettings['require_terms_acceptance'],
            'defaultCountryCode' => $authSettings['default_country_code'],
            'welcomeConnects' => $connectsRules['welcome_grant'],
            'initialReferralCode' => $referralCode,
            'initialIntent' => $initialIntent,
            'currencies' => Currency::query()
                ->where('is_active', true)
                ->orderByDesc('is_base')
                ->orderBy('code')
                ->get(['code', 'name', 'symbol'])
                ->values(),
            'passwordPolicy' => [
                'minLength' => app()->isProduction() ? 10 : 8,
                'requireMixedCaseAndNumbers' => app()->isProduction(),
            ],
        ]);
    }

    public function store(RegisterRequest $request, RegisterMember $registerMember): RedirectResponse
    {
        $siteSettings = PlatformSetting::siteSettings();
        if (! $siteSettings['allow_new_registrations']) {
            RegistrationEvent::query()->create([
                'email' => (string) $request->input('email', ''),
                'username' => is_string($request->input('username')) ? $request->input('username') : null,
                'intent' => (string) ($request->input('intent') ?: 'buyer'),
                'provider' => 'email',
                'country_code' => is_string($request->input('country_code')) ? $request->input('country_code') : null,
                'status' => 'blocked_disabled',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 250),
                'created_at' => now(),
            ]);

            return back()->withErrors([
                'email' => __('New user registrations are currently paused by site administrators.'),
            ]);
        }

        $validated = $request->validated();

        $user = $registerMember->handle(
            attributes: [
                'name' => (string) $validated['name'],
                'username' => (string) $validated['username'],
                'email' => (string) $validated['email'],
                'password' => (string) $validated['password'],
                'country_code' => isset($validated['country_code']) ? (string) $validated['country_code'] : null,
                'timezone' => isset($validated['timezone']) ? (string) $validated['timezone'] : null,
                'currency' => isset($validated['currency']) ? (string) $validated['currency'] : null,
                'referral_code' => isset($validated['referral_code']) ? (string) $validated['referral_code'] : null,
                'terms_accepted' => $request->boolean('terms_accepted', true),
                'signup_ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'auth_provider' => 'email',
            ],
            intent: AccountMode::from((string) $validated['intent']),
        );

        if (! $user->hasVerifiedEmail()) {
            event(new Registered($user));
        }

        Auth::login($user);

        return to_route('dashboard');
    }
}
