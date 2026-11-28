<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Wallet\ApproveAndPayWithdrawalAction;
use App\Actions\Wallet\RejectWithdrawalAction;
use App\Enums\PayoutMethodType;
use App\Enums\WithdrawalStatus;
use App\Http\Controllers\Controller;
use App\Models\PayoutMethod;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WithdrawalController extends Controller
{
    public function index(Request $request, PaymentGatewayManager $gateways): Response
    {
        $statusFilter = $request->string('status', 'pending')->toString();
        $stripeConnectActive = $gateways->isConnectPayoutsEnabled();

        $withdrawals = Withdrawal::query()
            ->when(
                in_array($statusFilter, ['pending', 'approved', 'paid', 'rejected', 'cancelled'], true),
                fn ($q) => $q->where('status', $statusFilter),
            )
            ->with([
                'user:id,name,username,email,country_code',
                'reviewer:id,name',
                'payoutMethod',
            ])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $pendingCount = Withdrawal::query()->where('status', WithdrawalStatus::Pending->value)->count();
        $pendingCents = (int) Withdrawal::query()->where('status', WithdrawalStatus::Pending->value)->sum('amount_cents');
        $paidCount = Withdrawal::query()->where('status', WithdrawalStatus::Paid->value)->count();
        $paidCents = (int) Withdrawal::query()->where('status', WithdrawalStatus::Paid->value)->sum('net_payout_cents');

        return Inertia::render('admin/withdrawals/index', [
            'statusFilter' => $statusFilter,
            'stripeConnectPayoutsEnabled' => $stripeConnectActive,
            'stripeLiveMode' => $gateways->isLiveMode(),
            'summary' => [
                'pending_count' => $pendingCount,
                'pending_cents' => $pendingCents,
                'paid_count' => $paidCount,
                'paid_cents' => $paidCents,
            ],
            'withdrawals' => collect($withdrawals->items())->map(function (Withdrawal $w) use ($stripeConnectActive) {
                /** @var PayoutMethod|null $method */
                $method = $w->payoutMethod;
                $details = $method !== null ? $method->details_encrypted : [];
                $acctId = (string) ($details['stripe_account_id'] ?? $details['identifier'] ?? '');
                $canAutoStripe = $stripeConnectActive
                    && $method !== null
                    && $method->type === PayoutMethodType::StripeConnect
                    && $method->is_verified
                    && str_starts_with($acctId, 'acct_');

                return [
                    'id' => $w->id,
                    'withdrawal_number' => $w->withdrawal_number,
                    'amount_cents' => $w->amount_cents,
                    'fee_cents' => $w->fee_cents,
                    'net_payout_cents' => $w->net_payout_cents,
                    'currency' => $w->currency,
                    'status' => $w->status->value,
                    'status_label' => $w->status->label(),
                    'payout_method' => $w->payout_method_snapshot,
                    'payout_method_verified' => $method !== null && $method->is_verified,
                    'can_auto_stripe_transfer' => $canAutoStripe,
                    'seller_note' => $w->seller_note,
                    'admin_note' => $w->admin_note,
                    'provider_reference' => $w->provider_reference,
                    'seller' => [
                        'id' => $w->user->id,
                        'name' => $w->user->name,
                        'username' => $w->user->username,
                        'email' => $w->user->email,
                        'country_code' => $w->user->country_code,
                    ],
                    'reviewer_name' => $w->reviewer?->name,
                    'paid_at' => $w->paid_at?->toIso8601String(),
                    'created_at' => $w->created_at?->toIso8601String(),
                ];
            })->values(),
            'pagination' => [
                'current_page' => $withdrawals->currentPage(),
                'last_page' => $withdrawals->lastPage(),
                'total' => $withdrawals->total(),
                'prev_url' => $withdrawals->previousPageUrl(),
                'next_url' => $withdrawals->nextPageUrl(),
            ],
        ]);
    }

    public function approveAndPay(
        Request $request,
        Withdrawal $withdrawal,
        ApproveAndPayWithdrawalAction $action,
    ): RedirectResponse {
        $data = $request->validate([
            'provider_reference' => ['nullable', 'string', 'max:120'],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $reviewer */
        $reviewer = $request->user();

        $paid = $action->execute(
            withdrawal: $withdrawal,
            reviewer: $reviewer,
            providerReference: $data['provider_reference'] ?? null,
            adminNote: $data['admin_note'] ?? null,
        );

        return back()->with('success', __("Withdrawal {$paid->withdrawal_number} approved and settled (Ref: {$paid->provider_reference})."));
    }

    public function reject(
        Request $request,
        Withdrawal $withdrawal,
        RejectWithdrawalAction $action,
    ): RedirectResponse {
        $data = $request->validate([
            'admin_note' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        /** @var User $reviewer */
        $reviewer = $request->user();

        $action->execute($withdrawal, $reviewer, (string) $data['admin_note']);

        return back()->with('success', __("Withdrawal {$withdrawal->withdrawal_number} rejected and refunded to seller wallet."));
    }
}
