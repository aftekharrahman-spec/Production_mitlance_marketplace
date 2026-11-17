<?php

namespace Database\Seeders;

use App\Enums\AccountMode;
use App\Enums\KycDocumentType;
use App\Enums\KycStatus;
use App\Enums\PayoutMethodType;
use App\Enums\Role;
use App\Models\KycVerification;
use App\Models\PayoutMethod;
use App\Models\PhoneVerification;
use App\Models\SellerProfile;
use App\Models\Skill;
use App\Models\TaxProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Local/demo accounts — one per role. Password for all: "password".
 * Never run in production.
 */
class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['Super Admin', 'superadmin', 'superadmin@hirely.test', [Role::SuperAdmin], true],
            ['Ava Admin', 'admin', 'admin@hirely.test', [Role::Admin], true],
            ['Sam Support', 'support', 'support@hirely.test', [Role::Support], true],
            ['Sofia Seller', 'sofia', 'seller@hirely.test', [Role::Buyer, Role::Seller], false],
            ['Ben Buyer', 'ben', 'buyer@hirely.test', [Role::Buyer], false],
        ];

        $users = [];

        foreach ($accounts as [$name, $username, $email, $roles, $isStaff]) {
            $user = User::factory()->create([
                'name' => $name,
                'username' => $username,
                'email' => $email,
            ]);

            $user->forceFill([
                'is_staff' => $isStaff,
                'active_mode' => in_array(Role::Seller, $roles, true) ? AccountMode::Seller : AccountMode::Buyer,
            ])->save();

            $user->syncRoles(array_map(fn (Role $r) => $r->value, $roles));
            $users[$username] = $user;
        }

        // Give Sofia Seller a verified seller profile so the 6-step Gig Wizard is ready to publish out of the box.
        if (isset($users['sofia'])) {
            $sofia = $users['sofia'];
            $sofia->forceFill(['headline' => 'Full-Stack Laravel & React Architect', 'country_code' => 'GB'])->save();

            $profile = SellerProfile::query()->create([
                'user_id' => $sofia->id,
                'display_name' => 'Sofia Rahman',
                'tagline' => 'Senior Laravel, Inertia & React SaaS Engineer',
                'bio' => 'With 8+ years building scalable international web applications, marketplaces, and Stripe-integrated SaaS products, I turn ambitious briefs into fast, maintainable production software backed by automated tests.',
                'languages' => [
                    ['language' => 'English', 'level' => 'Native'],
                    ['language' => 'Bengali', 'level' => 'Native'],
                ],
                'education' => [
                    ['school' => 'University of Manchester', 'degree' => 'B.Sc.', 'title' => 'Computer Science', 'year' => '2018'],
                ],
                'certifications' => [
                    ['name' => 'AWS Certified Solutions Architect', 'issuer' => 'Amazon Web Services', 'year' => '2024'],
                ],
                'portfolio_urls' => ['https://sofia.studio'],
                'onboarding_step' => 4,
            ]);
            $profile->forceFill(['onboarding_completed_at' => now()])->save();

            $skillIds = Skill::query()->whereIn('slug', ['laravel', 'react', 'typescript', 'tailwind-css'])->pluck('id');
            foreach ($skillIds as $skillId) {
                $profile->skills()->attach($skillId, ['experience_level' => 'expert']);
            }

            PhoneVerification::query()->create([
                'user_id' => $sofia->id,
                'country_dial_code' => '+44',
                'phone_number' => '7700900123',
                'code_hash' => Hash::make('123456'),
                'expires_at' => now()->addMinutes(10),
                'verified_at' => now(),
            ]);

            $kyc = KycVerification::query()->create([
                'user_id' => $sofia->id,
                'document_type' => KycDocumentType::Passport,
                'document_number_last4' => '8492',
                'document_number_encrypted' => 'GB-PASS-8492',
                'country_code' => 'GB',
                'front_path' => 'kyc/demo-front.txt',
                'back_path' => null,
                'selfie_path' => 'kyc/demo-selfie.txt',
            ]);
            $kyc->forceFill(['status' => KycStatus::Approved, 'reviewed_at' => now()])->save();

            TaxProfile::query()->create([
                'user_id' => $sofia->id,
                'tax_classification' => 'individual',
                'legal_name' => 'Sofia Rahman',
                'country_code' => 'GB',
                'tax_id_last4' => '9910',
                'tax_id_encrypted' => 'GB-UTR-9910',
                'address_line1' => '221B Baker Street',
                'city' => 'London',
                'postal_code' => 'NW1 6XE',
                'is_us_person' => false,
                'w8_certified_at' => now(),
            ]);

            PayoutMethod::query()->create([
                'user_id' => $sofia->id,
                'type' => PayoutMethodType::StripeConnect,
                'label' => 'Primary UK Bank via Stripe',
                'currency' => 'USD',
                'masked_account' => 'acct_****4242',
                'details_encrypted' => ['account' => 'acct_demo_sofia_4242'],
                'is_default' => true,
            ]);
        }

        User::factory(20)->create()->each(fn (User $u) => $u->assignRole(Role::Buyer->value));
    }
}
