<?php

namespace Database\Seeders;

use App\Enums\AccountMode;
use App\Enums\KycDocumentType;
use App\Enums\KycStatus;
use App\Enums\PayoutMethodType;
use App\Enums\Role;
use App\Enums\UserStatus;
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
 * Production-safe, idempotent starter accounts for all 5 Mitlance RBAC roles.
 * Never depends on Faker/dev packages and never overwrites passwords of existing accounts.
 */
class StarterAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $defaultPassword = (string) config('app.starter_password', 'Mitlance@2026!');

        $accounts = [
            [
                'name' => 'Mitlance Super Admin',
                'username' => 'superadmin',
                'email' => 'superadmin@mitlance.com',
                'roles' => [Role::SuperAdmin],
                'is_staff' => true,
                'active_mode' => AccountMode::Buyer,
                'headline' => 'Platform Owner & Principal Administrator',
                'country_code' => 'BD',
            ],
            [
                'name' => 'Mitlance Operations Admin',
                'username' => 'admin_ops',
                'email' => 'admin@mitlance.com',
                'roles' => [Role::Admin],
                'is_staff' => true,
                'active_mode' => AccountMode::Buyer,
                'headline' => 'Marketplace Governance & Moderation Admin',
                'country_code' => 'BD',
            ],
            [
                'name' => 'Mitlance Support Desk',
                'username' => 'support_desk',
                'email' => 'support@mitlance.com',
                'roles' => [Role::Support],
                'is_staff' => true,
                'active_mode' => AccountMode::Buyer,
                'headline' => 'Dispute Mediation & Trust Support Agent',
                'country_code' => 'BD',
            ],
            [
                'name' => 'Aftekhar Studio (Seller)',
                'username' => 'mitlance_seller',
                'email' => 'seller@mitlance.com',
                'roles' => [Role::Buyer, Role::Seller],
                'is_staff' => false,
                'active_mode' => AccountMode::Seller,
                'headline' => 'Full-Stack Web, AI & SaaS Marketplace Specialist',
                'country_code' => 'BD',
            ],
            [
                'name' => 'Mitlance Client (Buyer)',
                'username' => 'mitlance_buyer',
                'email' => 'buyer@mitlance.com',
                'roles' => [Role::Buyer],
                'is_staff' => false,
                'active_mode' => AccountMode::Buyer,
                'headline' => 'Enterprise Client & Product Owner',
                'country_code' => 'US',
            ],
        ];

        $seeded = [];

        foreach ($accounts as $spec) {
            $user = User::query()->where('email', $spec['email'])->first();

            if (! $user) {
                $username = User::query()->where('username', $spec['username'])->exists()
                    ? $spec['username'].'_mitlance'
                    : $spec['username'];

                $user = User::query()->create([
                    'name' => $spec['name'],
                    'username' => $username,
                    'email' => $spec['email'],
                    'password' => Hash::make($defaultPassword),
                    'headline' => $spec['headline'],
                    'country_code' => $spec['country_code'],
                    'timezone' => 'UTC',
                    'locale' => 'en',
                    'currency' => 'USD',
                ]);

                $user->forceFill([
                    'is_staff' => $spec['is_staff'],
                    'active_mode' => $spec['active_mode'],
                    'status' => UserStatus::Active,
                    'email_verified_at' => now(),
                    'connects_balance' => 60,
                ])->save();
            } else {
                if ($user->email_verified_at === null) {
                    $user->forceFill(['email_verified_at' => now()])->save();
                }
            }

            $user->syncRoles(array_map(fn (Role $role): string => $role->value, $spec['roles']));
            $seeded[$spec['username']] = $user;
        }

        $this->ensureVerifiedSellerOnboarding($seeded['mitlance_seller']);
    }

    private function ensureVerifiedSellerOnboarding(User $seller): void
    {
        $profile = SellerProfile::query()->firstOrCreate(
            ['user_id' => $seller->id],
            [
                'display_name' => 'Aftekhar Studio',
                'tagline' => 'Verified Senior Web, Mobile & AI Solutions Architect',
                'bio' => 'Building scalable web platforms, SaaS dashboards, API integrations, and production marketplaces with clean engineering and reliable on-time delivery.',
                'languages' => [
                    ['language' => 'English', 'level' => 'Fluent'],
                    ['language' => 'Bengali', 'level' => 'Native'],
                ],
                'education' => [
                    ['school' => 'Computer Science & Engineering', 'degree' => 'B.Sc.', 'title' => 'Software Engineering', 'year' => '2023'],
                ],
                'certifications' => [
                    ['name' => 'Laravel & React Full-Stack Architect', 'issuer' => 'Mitlance Verified', 'year' => '2026'],
                ],
                'portfolio_urls' => ['https://mitlance.com'],
                'onboarding_step' => 4,
            ]
        );

        if ($profile->onboarding_completed_at === null) {
            $profile->forceFill(['onboarding_completed_at' => now()])->save();
        }

        $skillIds = Skill::query()
            ->whereIn('slug', ['laravel', 'react', 'typescript', 'tailwind-css'])
            ->pluck('id')
            ->all();

        if (count($skillIds) > 0) {
            $syncData = [];
            foreach ($skillIds as $skillId) {
                $syncData[$skillId] = ['experience_level' => 'expert'];
            }
            $profile->skills()->syncWithoutDetaching($syncData);
        }

        if (! $seller->phoneVerifications()->whereNotNull('verified_at')->exists()) {
            $phone = PhoneVerification::query()->create([
                'user_id' => $seller->id,
                'country_dial_code' => '+880',
                'phone_number' => '1700000000',
                'code_hash' => Hash::make('123456'),
                'expires_at' => now()->addMinutes(10),
            ]);
            $phone->forceFill(['verified_at' => now()])->save();
        }

        if (! $seller->kycVerifications()->where('status', KycStatus::Approved->value)->exists()) {
            $kyc = KycVerification::query()->create([
                'user_id' => $seller->id,
                'document_type' => KycDocumentType::NationalId,
                'document_number_last4' => '2026',
                'document_number_encrypted' => 'MITLANCE-VERIFIED-2026',
                'country_code' => 'BD',
                'front_path' => 'kyc/starter-verified-front.txt',
                'back_path' => null,
                'selfie_path' => 'kyc/starter-verified-selfie.txt',
            ]);
            $kyc->forceFill([
                'status' => KycStatus::Approved,
                'reviewed_at' => now(),
            ])->save();
        }

        TaxProfile::query()->firstOrCreate(
            ['user_id' => $seller->id],
            [
                'tax_classification' => 'individual',
                'legal_name' => 'Aftekhar Studio',
                'country_code' => 'BD',
                'tax_id_last4' => '8826',
                'tax_id_encrypted' => 'BD-TIN-8826',
                'address_line1' => 'Dhaka Digital Hub',
                'city' => 'Dhaka',
                'postal_code' => '1212',
                'is_us_person' => false,
                'w8_certified_at' => now(),
            ]
        );

        PayoutMethod::query()->firstOrCreate(
            ['user_id' => $seller->id],
            [
                'type' => PayoutMethodType::StripeConnect,
                'label' => 'Primary Payout Account',
                'currency' => 'USD',
                'masked_account' => 'acct_****2026',
                'details_encrypted' => ['account' => 'starter_seller_payout_2026'],
                'is_default' => true,
            ]
        );
    }
}
