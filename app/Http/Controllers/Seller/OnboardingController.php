<?php

namespace App\Http\Controllers\Seller;

use App\Enums\PayoutMethodType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Seller\SavePayoutMethodRequest;
use App\Http\Requests\Seller\SaveProfileOnboardingRequest;
use App\Http\Requests\Seller\SaveSkillsOnboardingRequest;
use App\Models\SellerProfile;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $profile = SellerProfile::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['display_name' => $user->name],
        );

        $profile->load('skills');

        return Inertia::render('seller/onboarding', [
            'profile' => [
                'display_name' => $profile->display_name,
                'tagline' => $profile->tagline ?? '',
                'bio' => $profile->bio ?? '',
                'country_code' => $user->country_code ?? 'US',
                'timezone' => $user->timezone ?? 'UTC',
                'languages' => $profile->languages ?? [['language' => 'English', 'level' => 'Fluent']],
                'education' => $profile->education ?? [],
                'certifications' => $profile->certifications ?? [],
                'portfolio_urls' => $profile->portfolio_urls ?? [],
                'onboarding_step' => $profile->onboarding_step,
                'onboarding_completed_at' => $profile->onboarding_completed_at,
                'skills' => array_map(fn (Skill $s) => [
                    'skill_id' => $s->id,
                    'name' => $s->name,
                    'experience_level' => (string) ($s->pivot?->getAttribute('experience_level') ?? 'intermediate'),
                ], $profile->skills->all()),
            ],
            'skillsCatalog' => Skill::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'category_id']),
            'verifications' => $user->verificationChecklist(),
            'taxProfile' => $user->taxProfile ? [
                'tax_classification' => $user->taxProfile->tax_classification,
                'legal_name' => $user->taxProfile->legal_name,
                'country_code' => $user->taxProfile->country_code,
                'tax_id_last4' => $user->taxProfile->tax_id_last4,
                'address_line1' => $user->taxProfile->address_line1,
                'city' => $user->taxProfile->city,
                'postal_code' => $user->taxProfile->postal_code,
                'is_us_person' => $user->taxProfile->is_us_person,
            ] : null,
            'payoutMethods' => $user->payoutMethods()
                ->latest('is_default')
                ->get(['id', 'type', 'label', 'currency', 'masked_account', 'is_default', 'is_verified']),
            'devOtp' => $request->session()->get('dev_otp'),
        ]);
    }

    public function saveProfile(SaveProfileOnboardingRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($user, $data) {
            $user->forceFill([
                'country_code' => strtoupper($data['country_code']),
                'timezone' => $data['timezone'],
                'headline' => $data['tagline'],
            ])->save();

            $profile = SellerProfile::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['display_name' => $user->name],
            );

            $profile->fill([
                'display_name' => trim($data['display_name']),
                'tagline' => trim($data['tagline']),
                'bio' => trim($data['bio']),
                'languages' => array_values($data['languages']),
                'onboarding_step' => max($profile->onboarding_step, 2),
            ])->save();
        });

        return back()->with('success', __('Seller profile saved.'));
    }

    public function saveSkills(SaveSkillsOnboardingRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($user, $data) {
            $profile = SellerProfile::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['display_name' => $user->name],
            );

            $sync = [];
            foreach ($data['skills'] as $item) {
                $sync[(int) $item['skill_id']] = ['experience_level' => $item['experience_level']];
            }
            $profile->skills()->sync($sync);

            $profile->fill([
                'education' => array_values($data['education'] ?? []),
                'certifications' => array_values($data['certifications'] ?? []),
                'portfolio_urls' => array_values($data['portfolio_urls'] ?? []),
                'onboarding_step' => max($profile->onboarding_step, 3),
            ])->save();
        });

        return back()->with('success', __('Skills & credentials saved.'));
    }

    public function savePayout(SavePayoutMethodRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();
        $identifier = trim($data['account_identifier']);
        $masked = strlen($identifier) > 4
            ? str_repeat('*', min(6, strlen($identifier) - 4)).substr($identifier, -4)
            : '****';

        DB::transaction(function () use ($user, $data, $identifier, $masked) {
            $user->payoutMethods()->update(['is_default' => false]);

            $user->payoutMethods()->create([
                'type' => PayoutMethodType::from($data['type']),
                'label' => trim($data['label']),
                'currency' => 'USD',
                'masked_account' => $masked,
                'details_encrypted' => ['identifier' => $identifier],
                'is_default' => true,
            ]);

            $profile = SellerProfile::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['display_name' => $user->name],
            );

            $profile->onboarding_step = 4;
            if (! empty($data['complete_onboarding'])) {
                $profile->forceFill(['onboarding_completed_at' => $profile->onboarding_completed_at ?? now()]);
            }
            $profile->save();
        });

        if (! empty($data['complete_onboarding'])) {
            return redirect()->route('seller.gigs.create')
                ->with('success', __('Onboarding complete! Let\'s create your first Gig.'));
        }

        return back()->with('success', __('Payout method saved.'));
    }
}
