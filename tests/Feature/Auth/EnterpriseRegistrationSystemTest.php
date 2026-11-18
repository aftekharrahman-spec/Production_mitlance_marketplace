<?php

use App\Enums\AccountMode;
use App\Enums\Role;
use App\Models\PlatformSetting;
use App\Models\RegistrationEvent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

test('admin allow_new_registrations toggle enforces paused registration state and logs blocked attempt', function () {
    PlatformSetting::setValue('site_settings', [
        ...PlatformSetting::siteSettings(),
        'allow_new_registrations' => false,
    ]);

    $this->get('/register')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->where('registrationsOpen', false)
        );

    $this->post('/register', [
        'name' => 'Paused User',
        'username' => 'paused_user',
        'email' => 'paused@gmail.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'intent' => 'buyer',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(User::query()->where('email', 'paused@gmail.com')->exists())->toBeFalse()
        ->and(RegistrationEvent::query()->where('status', 'blocked_disabled')->where('email', 'paused@gmail.com')->exists())->toBeTrue();
});

test('live username availability endpoint validates syntax, detects reserved or taken handles, and suggests available handles', function () {
    User::factory()->create(['username' => 'aftekhar_studio']);

    // Taken username returns available=false + available suggestions
    $taken = $this->getJson(route('register.check-username', ['username' => 'aftekhar_studio']))
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('available', false)
        ->json();

    expect($taken['suggestions'])->toBeArray()->not->toBeEmpty();

    // Reserved username returns valid=false
    $this->getJson(route('register.check-username', ['username' => 'mitlance']))
        ->assertOk()
        ->assertJsonPath('valid', false)
        ->assertJsonPath('available', false);

    // Clean unused username returns valid=true, available=true
    $this->getJson(route('register.check-username', ['username' => 'fresh_creator_99']))
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('available', true);
});

test('disposable or blocked email domains are rejected at registration and audited', function () {
    $this->post('/register', [
        'name' => 'Spam Tester',
        'username' => 'spam_tester_1',
        'email' => 'throwaway@mailinator.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'intent' => 'buyer',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(User::query()->where('email', 'throwaway@mailinator.com')->exists())->toBeFalse()
        ->and(RegistrationEvent::query()->where('status', 'blocked_domain')->where('email', 'throwaway@mailinator.com')->exists())->toBeTrue();
});

test('referral registration credits Connects bonuses to both inviter and new member and stores localization & terms consent', function () {
    $inviter = User::factory()->buyer()->create([
        'referral_code' => 'MIT-INVITE1',
        'connects_balance' => 60,
    ]);

    // Check live referral validation endpoint
    $this->getJson(route('register.check-referral', ['code' => 'MIT-INVITE1']))
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('referrer_name', $inviter->name);

    $this->post('/register', [
        'name' => 'Referred Seller',
        'username' => 'referred_seller',
        'email' => 'referred.seller@gmail.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'intent' => 'seller',
        'country_code' => 'BD',
        'timezone' => 'Asia/Dhaka',
        'currency' => 'EUR',
        'referral_code' => 'mit-invite1',
        'terms_accepted' => true,
    ])->assertRedirect(route('dashboard', absolute: false));

    $newUser = User::query()->where('email', 'referred.seller@gmail.com')->firstOrFail();

    $welcome = PlatformSetting::connectsRules()['welcome_grant'];
    $refereeBonus = PlatformSetting::authSettings()['referral_referee_bonus_connects'];
    $referrerBonus = PlatformSetting::authSettings()['referral_referrer_bonus_connects'];

    expect($newUser->referred_by_user_id)->toBe($inviter->id)
        ->and($newUser->referral_code)->not->toBeNull()->toStartWith('MIT-')
        ->and($newUser->connects_balance)->toBe($welcome + $refereeBonus)
        ->and($inviter->fresh()->connects_balance)->toBe(60 + $referrerBonus)
        ->and($newUser->country_code)->toBe('BD')
        ->and($newUser->timezone)->toBe('Asia/Dhaka')
        ->and($newUser->currency)->toBe('EUR')
        ->and($newUser->terms_accepted_at)->not->toBeNull()
        ->and($newUser->registration_source)->toBe('referral')
        ->and($newUser->active_mode)->toBe(AccountMode::Seller);

    expect(RegistrationEvent::query()->where('user_id', $newUser->id)->where('status', 'completed')->exists())->toBeTrue();
});

test('admin can configure Google OAuth credentials, referral rewards, and anti-abuse settings securely', function () {
    $admin = User::factory()->staff(Role::SuperAdmin)->create();
    $buyer = User::factory()->buyer()->create();

    $this->actingAs($buyer)
        ->put(route('admin.settings.update', 'auth_settings'), [
            'google_oauth_enabled' => true,
        ])
        ->assertForbidden();

    $this->actingAs($admin)
        ->from('/admin/settings')
        ->put(route('admin.settings.update', 'auth_settings'), [
            'google_oauth_enabled' => true,
            'google_client_id' => '123456-test.apps.googleusercontent.com',
            'google_client_secret' => 'GOCSPX-super-secret-value',
            'referral_program_enabled' => true,
            'referral_referrer_bonus_connects' => 25,
            'referral_referee_bonus_connects' => 30,
            'require_terms_acceptance' => true,
            'blocked_email_domains' => 'mailinator.com,spambox.org',
            'default_country_code' => 'bd',
        ])
        ->assertRedirect('/admin/settings');

    $safe = PlatformSetting::safeAuthSettings();
    expect($safe['google_oauth_ready'])->toBeTrue()
        ->and($safe['google_client_id'])->toBe('123456-test.apps.googleusercontent.com')
        ->and($safe['has_google_secret'])->toBeTrue()
        ->and($safe['referral_referrer_bonus_connects'])->toBe(25)
        ->and($safe['default_country_code'])->toBe('BD')
        ->and(PlatformSetting::decryptedGoogleClientSecret())->toBe('GOCSPX-super-secret-value');
});

test('google OAuth 2.0 flow creates a verified seller account on callback and logs returning user in seamlessly', function () {
    $admin = User::factory()->staff(Role::SuperAdmin)->create();
    $this->actingAs($admin)
        ->put(route('admin.settings.update', 'auth_settings'), [
            'google_oauth_enabled' => true,
            'google_client_id' => 'mitlance-client-id',
            'google_client_secret' => 'mitlance-client-secret',
            'referral_program_enabled' => true,
            'referral_referrer_bonus_connects' => 10,
            'referral_referee_bonus_connects' => 15,
            'require_terms_acceptance' => true,
            'blocked_email_domains' => 'mailinator.com',
            'default_country_code' => 'BD',
        ]);
    $this->post('/logout');

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'ya29.mock-google-token',
            'token_type' => 'Bearer',
        ], 200),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
            'sub' => 'google-sub-99887766',
            'email' => 'google.creator@gmail.com',
            'email_verified' => true,
            'name' => 'Google Creator',
            'picture' => 'https://lh3.googleusercontent.com/a/mock-avatar',
        ], 200),
    ]);

    $redirect = $this->get(route('auth.google.redirect', ['intent' => 'seller']))
        ->assertRedirectContains('https://accounts.google.com/o/oauth2/v2/auth');

    $location = (string) $redirect->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $queryParams);

    $this->get(route('auth.google.callback', [
        'state' => $queryParams['state'],
        'code' => 'mock-auth-code',
    ]))->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
    $googleUser = User::query()->where('email', 'google.creator@gmail.com')->firstOrFail();

    expect($googleUser->google_id)->toBe('google-sub-99887766')
        ->and($googleUser->auth_provider)->toBe('google')
        ->and($googleUser->avatar)->toBe('https://lh3.googleusercontent.com/a/mock-avatar')
        ->and($googleUser->hasVerifiedEmail())->toBeTrue()
        ->and($googleUser->hasAllRoles([Role::Buyer->value, Role::Seller->value]))->toBeTrue()
        ->and($googleUser->active_mode)->toBe(AccountMode::Seller);
});

test('google OAuth redirect shows friendly error notice when not configured yet', function () {
    $this->from('/register')
        ->get(route('auth.google.redirect'))
        ->assertRedirect('/register')
        ->assertSessionHas('error');
});
