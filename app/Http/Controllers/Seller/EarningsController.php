<?php

namespace App\Http\Controllers\Seller;

use App\Actions\Wallet\CancelWithdrawalAction;
use App\Actions\Wallet\RequestWithdrawalAction;
use App\Enums\PayoutMethodType;
use App\Enums\WithdrawalStatus;
use App\Http\Controllers\Controller;
use App\Models\LedgerEntry;
use App\Models\PayoutMethod;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\EscrowLedgerService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\StripePaymentGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

class EarningsController extends Controller
{
    public function index(
        Request $request,
        EscrowLedgerService $ledger,
        PaymentGatewayManager $gateways,
    ): Response {
        /** @var User $seller */
        $seller = $request->user();

        $wallet = $ledger->userWallet($seller->id);
        $balances = $ledger->sellerBalances($seller->id);

        $pendingWithdrawalCents = (int) $seller->withdrawals()
            ->whereIn('status', [WithdrawalStatus::Pending->value, WithdrawalStatus::Approved->value])
            ->sum('amount_cents');

        $withdrawnTotalCents = (int) $seller->withdrawals()
            ->where('status', WithdrawalStatus::Paid->value)
            ->sum('net_payout_cents');

        $payoutMethodModels = $seller->payoutMethods()
            ->orderByDesc('is_default')
            ->latest('id')
            ->get();

        $stripeConnectMethod = $payoutMethodModels->first(
            fn (PayoutMethod $pm): bool => $pm->type === PayoutMethodType::StripeConnect
                && is_string($pm->details_encrypted['stripe_account_id'] ?? null)
                && str_starts_with($pm->details_encrypted['stripe_account_id'], 'acct_'),
        );

        $payoutMethods = $payoutMethodModels
            ->map(fn (PayoutMethod $pm) => [
                'id' => $pm->id,
                'type' => $pm->type->value,
                'type_label' => $pm->type->label(),
                'label' => $pm->label,
                'currency' => $pm->currency,
                'masked_account' => $pm->masked_account,
                'is_default' => $pm->is_default,
                'is_verified' => $pm->is_verified,
            ])
            ->values();

        $withdrawals = $seller->withdrawals()
            ->paginate(10, ['*'], 'wpage')
            ->withQueryString();

        $ledgerEntries = LedgerEntry::query()
            ->where('wallet_id', $wallet->id)
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (LedgerEntry $entry) => [
                'id' => $entry->id,
                'direction' => $entry->direction->value,
                'bucket' => $entry->bucket->value,
                'entry_type' => $entry->entry_type->value,
                'entry_label' => $entry->entry_type->label(),
                'amount_cents' => $entry->amount_cents,
                'description' => $entry->description,
                'available_at' => $entry->available_at?->toIso8601String(),
                'created_at' => $entry->created_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('seller/earnings', [
            'balances' => [
                ...$balances,
                'pending_withdrawal_cents' => $pendingWithdrawalCents,
                'withdrawn_total_cents' => $withdrawnTotalCents,
            ],
            'withdrawalRules' => PlatformSetting::withdrawalRules(),
            'kycApproved' => $seller->hasApprovedKyc(),
            'stripeConnect' => [
                'enabled' => $gateways->isConnectPayoutsEnabled(),
                'is_live' => $gateways->isLiveMode(),
                'has_account' => $stripeConnectMethod !== null,
                'is_verified' => $stripeConnectMethod !== null && $stripeConnectMethod->is_verified,
                'masked_account' => $stripeConnectMethod?->masked_account,
            ],
            'clearanceSchedule' => $ledger->upcomingClearanceSchedule($seller->id)->values(),
            'payoutMethods' => $payoutMethods,
            'withdrawals' => collect($withdrawals->items())->map(fn (Withdrawal $w) => [
                'id' => $w->id,
                'withdrawal_number' => $w->withdrawal_number,
                'amount_cents' => $w->amount_cents,
                'fee_cents' => $w->fee_cents,
                'net_payout_cents' => $w->net_payout_cents,
                'currency' => $w->currency,
                'payout_method' => $w->payout_method_snapshot,
                'status' => $w->status->value,
                'status_label' => $w->status->label(),
                'seller_note' => $w->seller_note,
                'admin_note' => $w->admin_note,
                'provider_reference' => $w->provider_reference,
                'can_cancel' => $w->status === WithdrawalStatus::Pending,
                'paid_at' => $w->paid_at?->toIso8601String(),
                'created_at' => $w->created_at?->toIso8601String(),
            ])->values(),
            'withdrawalsPagination' => [
                'current_page' => $withdrawals->currentPage(),
                'last_page' => $withdrawals->lastPage(),
                'total' => $withdrawals->total(),
                'prev_url' => $withdrawals->previousPageUrl(),
                'next_url' => $withdrawals->nextPageUrl(),
            ],
            'ledgerEntries' => $ledgerEntries,
        ]);
    }

    /**
     * Launch official Stripe Connect Express Partner Onboarding so sellers can receive automated Stripe Transfers.
     */
    public function connectStripeExpress(
        Request $request,
        PaymentGatewayManager $gateways,
        StripePaymentGateway $stripe,
    ): HttpResponse|RedirectResponse {
        if (! $gateways->isConnectPayoutsEnabled()) {
            return redirect()
                ->route('seller.earnings.index')
                ->with('error', __('Stripe Connect Express payouts are not currently enabled by the platform administrator.'));
        }

        /** @var User $seller */
        $seller = $request->user();

        $existingMethod = $seller->payoutMethods()
            ->where('type', PayoutMethodType::StripeConnect->value)
            ->get()
            ->first(fn (PayoutMethod $pm): bool => is_string($pm->details_encrypted['stripe_account_id'] ?? null)
                && str_starts_with($pm->details_encrypted['stripe_account_id'], 'acct_'));

        try {
            if ($existingMethod !== null) {
                $accountId = (string) $existingMethod->details_encrypted['stripe_account_id'];
            } else {
                $created = $stripe->createConnectExpressAccount($seller);
                $accountId = $created['account_id'];
                $masked = 'acct_••••'.substr($accountId, -4);

                DB::transaction(function () use ($seller, $accountId, $masked, $created) {
                    $hasDefault = $seller->payoutMethods()->where('is_default', true)->exists();
                    $method = $seller->payoutMethods()->create([
                        'type' => PayoutMethodType::StripeConnect,
                        'label' => 'Stripe Connect Express (USD)',
                        'currency' => 'USD',
                        'masked_account' => $masked,
                        'details_encrypted' => [
                            'stripe_account_id' => $accountId,
                            'identifier' => $accountId,
                            'onboarding_type' => 'express',
                        ],
                        'is_default' => ! $hasDefault,
                    ]);

                    if ($created['payouts_enabled']) {
                        $method->forceFill(['is_verified' => true])->save();
                    }
                });
            }

            $onboardingUrl = $stripe->createAccountOnboardingLink(
                accountId: $accountId,
                refreshUrl: route('seller.payout-methods.stripe.refresh'),
                returnUrl: route('seller.payout-methods.stripe.return'),
            );
        } catch (Throwable $e) {
            return redirect()
                ->route('seller.earnings.index')
                ->with('error', __('Unable to launch Stripe Connect onboarding: :msg', ['msg' => $e->getMessage()]));
        }

        return Inertia::location($onboardingUrl);
    }

    /**
     * Server-to-server verification after seller returns from Stripe Connect Express onboarding.
     */
    public function stripeConnectReturn(
        Request $request,
        PaymentGatewayManager $gateways,
        StripePaymentGateway $stripe,
    ): RedirectResponse {
        if (! $gateways->isStripeActive()) {
            return redirect()->route('seller.earnings.index');
        }

        /** @var User $seller */
        $seller = $request->user();

        $method = $seller->payoutMethods()
            ->where('type', PayoutMethodType::StripeConnect->value)
            ->get()
            ->first(fn (PayoutMethod $pm): bool => is_string($pm->details_encrypted['stripe_account_id'] ?? null)
                && str_starts_with($pm->details_encrypted['stripe_account_id'], 'acct_'));

        if (! $method) {
            return redirect()->route('seller.earnings.index')->with('error', __('No Stripe Connect account found to verify.'));
        }

        $accountId = (string) $method->details_encrypted['stripe_account_id'];

        try {
            $account = $stripe->retrieveConnectAccount($accountId);
        } catch (Throwable $e) {
            return redirect()
                ->route('seller.earnings.index')
                ->with('error', __('Unable to verify your Stripe Connect status: :msg', ['msg' => $e->getMessage()]));
        }

        $method->forceFill(['is_verified' => $account['payouts_enabled']])->save();

        if ($account['payouts_enabled']) {
            return redirect()
                ->route('seller.earnings.index')
                ->with('success', __('Stripe Connect Express verified! Your account is now enabled for automated payouts.'));
        }

        return redirect()
            ->route('seller.earnings.index')
            ->with('info', __('Stripe Connect onboarding saved. Complete any remaining Stripe verification steps to enable automated payouts.'));
    }

    public function requestWithdrawal(Request $request, RequestWithdrawalAction $action): RedirectResponse
    {
        $data = $request->validate([
            'payout_method_id' => ['required', 'integer', 'exists:payout_methods,id'],
            'amount_dollars' => ['required', 'numeric', 'min:1', 'max:100000'],
            'seller_note' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $seller */
        $seller = $request->user();

        /** @var PayoutMethod $method */
        $method = PayoutMethod::query()->findOrFail((int) $data['payout_method_id']);
        $amountCents = (int) round(((float) $data['amount_dollars']) * 100);

        $withdrawal = $action->execute(
            seller: $seller,
            method: $method,
            amountCents: $amountCents,
            sellerNote: $data['seller_note'] ?? null,
        );

        return back()->with('success', __("Withdrawal {$withdrawal->withdrawal_number} submitted for finance approval."));
    }

    public function cancelWithdrawal(Withdrawal $withdrawal, CancelWithdrawalAction $action): RedirectResponse
    {
        Gate::authorize('cancel', $withdrawal);

        $action->execute($withdrawal);

        return back()->with('success', __('Withdrawal request cancelled and funds returned to available balance.'));
    }

    public function storePayoutMethod(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::enum(PayoutMethodType::class)],
            'label' => ['required', 'string', 'min:3', 'max:80'],
            'account_identifier' => ['required', 'string', 'min:4', 'max:120'],
            'make_default' => ['nullable', 'boolean'],
        ]);

        /** @var User $seller */
        $seller = $request->user();
        $identifier = trim((string) $data['account_identifier']);
        $masked = strlen($identifier) > 4
            ? str_repeat('*', min(6, strlen($identifier) - 4)).substr($identifier, -4)
            : '****';

        DB::transaction(function () use ($seller, $data, $identifier, $masked) {
            $hasExisting = $seller->payoutMethods()->exists();
            $isDefault = ! $hasExisting || ! empty($data['make_default']);

            if ($isDefault) {
                $seller->payoutMethods()->update(['is_default' => false]);
            }

            $seller->payoutMethods()->create([
                'type' => PayoutMethodType::from((string) $data['type']),
                'label' => trim((string) $data['label']),
                'currency' => 'USD',
                'masked_account' => $masked,
                'details_encrypted' => ['identifier' => $identifier],
                'is_default' => $isDefault,
            ]);
        });

        return back()->with('success', __('Payout method saved cleanly.'));
    }

    public function setDefaultPayoutMethod(Request $request, PayoutMethod $payoutMethod): RedirectResponse
    {
        Gate::authorize('manage', $payoutMethod);

        /** @var User $seller */
        $seller = $request->user();

        DB::transaction(function () use ($seller, $payoutMethod) {
            $seller->payoutMethods()->update(['is_default' => false]);
            $payoutMethod->forceFill(['is_default' => true])->save();
        });

        return back()->with('success', __('Default payout method updated.'));
    }

    public function destroyPayoutMethod(PayoutMethod $payoutMethod): RedirectResponse
    {
        Gate::authorize('manage', $payoutMethod);

        if ($payoutMethod->is_default) {
            return back()->with('error', __('Switch your default payout method before deleting this account.'));
        }

        $payoutMethod->delete();

        return back()->with('success', __('Payout method removed.'));
    }
}
