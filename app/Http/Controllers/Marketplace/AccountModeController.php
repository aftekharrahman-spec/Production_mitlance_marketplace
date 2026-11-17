<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Sellers\ActivateSellerAccount;
use App\Enums\AccountMode;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountModeController extends Controller
{
    /**
     * Switch between buyer and seller mode.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::enum(AccountMode::class)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $mode = AccountMode::from($validated['mode']);

        if ($mode === AccountMode::Seller && ! $user->isSeller()) {
            return redirect()->route('seller.activate.show');
        }

        $user->forceFill(['active_mode' => $mode])->save();

        return redirect()->route('dashboard')->with('success', $mode === AccountMode::Seller
            ? __('Switched to selling.')
            : __('Switched to buying.'));
    }

    /**
     * Activate seller capability on the account and route into Seller Onboarding.
     */
    public function activateSeller(Request $request, ActivateSellerAccount $activateSeller): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $profile = $activateSeller->handle($user);

        if (! $profile->hasCompletedOnboarding()) {
            return redirect()->route('seller.onboarding.show')
                ->with('success', __('Seller mode enabled! Complete your profile to stand out.'));
        }

        return redirect()->route('dashboard')->with('success', __('Welcome back to selling on :app!', ['app' => config('app.name')]));
    }
}
