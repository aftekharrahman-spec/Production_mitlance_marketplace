<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\AccountMode;
use App\Enums\Role;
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
     * Activate seller capability on the account.
     * Phase 2 replaces this with the full onboarding wizard (profile, skills, KYC, payout).
     */
    public function activateSeller(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->isSeller()) {
            $user->assignRole(Role::Seller->value);
        }

        $user->forceFill(['active_mode' => AccountMode::Seller])->save();

        return redirect()->route('dashboard')->with('success', __('Welcome to selling on :app!', ['app' => config('app.name')]));
    }
}
