<?php

use App\Enums\Role;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StarterAccountsSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
});

test('starter accounts seeder creates verified accounts for every role and is idempotent', function () {
    $this->seed(StarterAccountsSeeder::class);

    $expected = [
        'superadmin@mitlance.com' => Role::SuperAdmin->value,
        'admin@mitlance.com' => Role::Admin->value,
        'support@mitlance.com' => Role::Support->value,
        'seller@mitlance.com' => Role::Seller->value,
        'buyer@mitlance.com' => Role::Buyer->value,
    ];

    foreach ($expected as $email => $roleName) {
        $user = User::query()->where('email', $email)->first();
        expect($user)->not->toBeNull("Missing starter user {$email}")
            ->and($user->hasVerifiedEmail())->toBeTrue()
            ->and($user->hasRole($roleName))->toBeTrue();
    }

    // Seller account is fully onboarded and ready to publish gigs
    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    expect($seller->sellerProfile)->not->toBeNull()
        ->and($seller->sellerProfile->onboarding_completed_at)->not->toBeNull()
        ->and($seller->verificationChecklist()['can_publish'])->toBeTrue();

    // Changing Super Admin password must NOT be overwritten on subsequent deploys
    $superAdmin = User::query()->where('email', 'superadmin@mitlance.com')->firstOrFail();
    $superAdmin->forceFill(['password' => Hash::make('CustomOwnerSecret99!')])->save();

    $this->seed(StarterAccountsSeeder::class);

    expect(User::query()->count())->toBe(5)
        ->and(Hash::check('CustomOwnerSecret99!', $superAdmin->fresh()->password))->toBeTrue();
});

test('registration auto-verifies users when SMTP is disabled and requires verification when live SMTP is enabled', function () {
    Notification::fake();

    // 1. Default state (SMTP disabled): user registers and is auto-verified so they are never stuck without email
    PlatformSetting::setValue('smtp_settings', ['enabled' => false, 'driver' => 'log']);

    $this->post('/register', [
        'name' => 'No Smtp Buyer',
        'username' => 'nosmtpbuyer',
        'email' => 'nosmtp@gmail.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'intent' => 'buyer',
    ])->assertRedirect(route('dashboard', absolute: false));

    $autoVerifiedUser = User::query()->where('email', 'nosmtp@gmail.com')->firstOrFail();
    expect($autoVerifiedUser->hasVerifiedEmail())->toBeTrue();
    Notification::assertNothingSent();

    $this->post('/logout');

    // 2. When live SMTP is enabled + require_email_verification=true, new users stay unverified and get verification email
    PlatformSetting::setValue('smtp_settings', [
        'enabled' => true,
        'driver' => 'smtp',
        'host' => 'smtp.gmail.com',
        'port' => 587,
    ]);
    PlatformSetting::setValue('site_settings', [
        ...PlatformSetting::siteSettings(),
        'require_email_verification' => true,
    ]);

    $this->post('/register', [
        'name' => 'Live Smtp Seller',
        'username' => 'livesmtpseller',
        'email' => 'livesmtp@gmail.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'intent' => 'seller',
    ])->assertRedirect(route('dashboard', absolute: false));

    $pendingUser = User::query()->where('email', 'livesmtp@gmail.com')->firstOrFail();
    expect($pendingUser->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($pendingUser, VerifyEmail::class);
});
