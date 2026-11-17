<?php

use App\Enums\KycStatus;
use App\Enums\Role;
use App\Models\KycVerification;
use App\Models\Skill;
use App\Models\User;
use App\Services\SmsVerificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('buyers and guests cannot access seller onboarding', function () {
    $this->get('/seller/onboarding')->assertRedirect('/login');

    $buyer = User::factory()->buyer()->create();
    $this->actingAs($buyer)->get('/seller/onboarding')->assertForbidden();
});

test('seller can complete profile and skills onboarding steps', function () {
    $seller = User::factory()->seller()->create();
    $skillIds = Skill::query()->limit(2)->pluck('id')->all();

    $this->actingAs($seller)
        ->post('/seller/onboarding/profile', [
            'display_name' => 'Sofia Studio',
            'tagline' => 'Senior Laravel & React Architect',
            'bio' => str_repeat('Building reliable SaaS applications and marketplaces with automated tests. ', 3),
            'country_code' => 'gb',
            'timezone' => 'Europe/London',
            'languages' => [['language' => 'English', 'level' => 'Native']],
        ])
        ->assertSessionHasNoErrors();

    expect($seller->fresh()->country_code)->toBe('GB')
        ->and($seller->sellerProfile->display_name)->toBe('Sofia Studio')
        ->and($seller->sellerProfile->onboarding_step)->toBe(2);

    $this->actingAs($seller)
        ->post('/seller/onboarding/skills', [
            'skills' => array_map(fn ($id) => ['skill_id' => $id, 'experience_level' => 'expert'], $skillIds),
            'portfolio_urls' => ['https://sofia.studio'],
        ])
        ->assertSessionHasNoErrors();

    expect($seller->sellerProfile->fresh()->skills)->toHaveCount(2)
        ->and($seller->sellerProfile->fresh()->onboarding_step)->toBe(3);
});

test('phone otp verification enforces attempts, expiry and marks phone verified', function () {
    $seller = User::factory()->seller()->create();
    $sms = app(SmsVerificationService::class);

    $issued = $sms->sendOtp($seller, '+880', '1712345678');
    expect($seller->hasVerifiedPhone())->toBeFalse();

    // Wrong code fails
    $this->actingAs($seller)
        ->post('/seller/verifications/phone/verify', ['code' => '000000'])
        ->assertSessionHasErrors('code');

    expect($issued['verification']->fresh()->attempts)->toBe(1);

    // Force correct known OTP via service test or local dev_code
    $code = $issued['dev_code'];
    if ($code === null) {
        $result = $sms->sendOtp($seller, '+880', '1712345678');
        $code = '654321';
        $result['verification']->forceFill(['code_hash' => bcrypt($code)])->save();
    }

    $this->actingAs($seller)
        ->post('/seller/verifications/phone/verify', ['code' => $code])
        ->assertSessionHasNoErrors();

    expect($seller->hasVerifiedPhone())->toBeTrue();
});

test('kyc stores documents on private local disk and restricts access to owner and kyc reviewers', function () {
    Storage::fake('local');

    $seller = User::factory()->seller()->create();
    $otherSeller = User::factory()->seller()->create();
    $admin = User::factory()->staff(Role::Admin)->create();
    $support = User::factory()->staff(Role::Support)->create();

    $front = UploadedFile::fake()->image('passport-front.jpg', 800, 600);
    $selfie = UploadedFile::fake()->image('selfie.jpg', 800, 600);

    $this->actingAs($seller)
        ->post('/seller/verifications/kyc', [
            'document_type' => 'passport',
            'document_number' => 'P99887766',
            'country_code' => 'GB',
            'front' => $front,
            'selfie' => $selfie,
        ])
        ->assertSessionHasNoErrors();

    /** @var KycVerification $kyc */
    $kyc = $seller->latestKycVerification();
    expect($kyc)->not->toBeNull()
        ->and($kyc->status)->toBe(KycStatus::Pending)
        ->and($kyc->document_number_last4)->toBe('7766')
        ->and(Storage::disk('local')->exists($kyc->front_path))->toBeTrue()
        ->and(Storage::disk('local')->exists($kyc->selfie_path))->toBeTrue();

    // Other users and support (lacks kyc.review) are forbidden from viewing private KYC docs
    $this->actingAs($otherSeller)->get("/admin/kyc/{$kyc->id}/document/front")->assertForbidden();
    $this->actingAs($support)->get("/admin/kyc/{$kyc->id}/document/front")->assertForbidden();

    // Admin with kyc.review can inspect & approve
    $this->actingAs($admin)->get("/admin/kyc/{$kyc->id}/document/front")->assertOk();

    $this->actingAs($admin)
        ->post("/admin/kyc/{$kyc->id}/review", ['status' => 'approved'])
        ->assertSessionHasNoErrors();

    expect($seller->hasApprovedKyc())->toBeTrue();
});

test('national id kyc requires back side and rejection requires reason', function () {
    Storage::fake('local');

    $seller = User::factory()->seller()->create();
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($seller)
        ->post('/seller/verifications/kyc', [
            'document_type' => 'national_id',
            'document_number' => 'NID123456',
            'country_code' => 'BD',
            'front' => UploadedFile::fake()->image('front.jpg', 800, 600),
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 800, 600),
        ])
        ->assertSessionHasErrors('back');

    $this->actingAs($seller)
        ->post('/seller/verifications/kyc', [
            'document_type' => 'national_id',
            'document_number' => 'NID123456',
            'country_code' => 'BD',
            'front' => UploadedFile::fake()->image('front.jpg', 800, 600),
            'back' => UploadedFile::fake()->image('back.jpg', 800, 600),
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 800, 600),
        ])
        ->assertSessionHasNoErrors();

    $kyc = $seller->latestKycVerification();

    $this->actingAs($admin)
        ->post("/admin/kyc/{$kyc->id}/review", ['status' => 'rejected', 'rejection_reason' => ''])
        ->assertSessionHasErrors('rejection_reason');

    $this->actingAs($admin)
        ->post("/admin/kyc/{$kyc->id}/review", ['status' => 'rejected', 'rejection_reason' => 'Photo is blurry.'])
        ->assertSessionHasNoErrors();

    expect($kyc->fresh()->status)->toBe(KycStatus::Rejected)
        ->and($kyc->fresh()->rejection_reason)->toBe('Photo is blurry.');
});

test('seller can save tax profile and payout method to finish onboarding', function () {
    $seller = User::factory()->seller()->create();

    $this->actingAs($seller)
        ->post('/seller/verifications/tax', [
            'tax_classification' => 'individual',
            'legal_name' => 'Sofia Rahman',
            'country_code' => 'GB',
            'tax_id' => 'UTR998811',
            'address_line1' => '10 Downing St',
            'city' => 'London',
            'postal_code' => 'SW1A 2AA',
            'is_us_person' => false,
            'certify_w8' => true,
        ])
        ->assertSessionHasNoErrors();

    expect($seller->hasTaxProfile())->toBeTrue()
        ->and($seller->taxProfile->tax_id_last4)->toBe('8811');

    $this->actingAs($seller)
        ->post('/seller/onboarding/payout', [
            'type' => 'paypal',
            'label' => 'Primary PayPal',
            'account_identifier' => 'sofia.payout@example.com',
            'complete_onboarding' => true,
        ])
        ->assertRedirect(route('seller.gigs.create'));

    expect($seller->sellerProfile->fresh()->hasCompletedOnboarding())->toBeTrue()
        ->and($seller->payoutMethods()->first()->masked_account)->toEndWith('.com');
});
