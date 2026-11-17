<?php

namespace App\Actions\Wallet;

use App\Enums\WithdrawalStatus;
use App\Models\PayoutMethod;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Notifications\MarketplaceAlert;
use App\Services\EscrowLedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestWithdrawalAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
    ) {}

    public function execute(
        User $seller,
        PayoutMethod $method,
        int $amountCents,
        ?string $sellerNote = null,
    ): Withdrawal {
        if ($seller->isStaff() || ! $seller->isSeller()) {
            throw ValidationException::withMessages([
                'amount_dollars' => __('Only active sellers may request withdrawals.'),
            ]);
        }

        if ($method->user_id !== $seller->id) {
            throw ValidationException::withMessages([
                'payout_method_id' => __('Selected payout method does not belong to your account.'),
            ]);
        }

        $rules = PlatformSetting::withdrawalRules();

        if ($rules['require_kyc_approved'] && ! $seller->hasApprovedKyc()) {
            throw ValidationException::withMessages([
                'kyc' => __('Identity verification (KYC) must be approved before withdrawing earnings.'),
            ]);
        }

        if ($amountCents < $rules['min_withdrawal_cents']) {
            $minDollars = number_format($rules['min_withdrawal_cents'] / 100, 2);

            throw ValidationException::withMessages([
                'amount_dollars' => __("Minimum withdrawal amount is \${$minDollars}."),
            ]);
        }

        if ($amountCents > $rules['max_withdrawal_cents']) {
            $maxDollars = number_format($rules['max_withdrawal_cents'] / 100, 2);

            throw ValidationException::withMessages([
                'amount_dollars' => __("Maximum single withdrawal limit is \${$maxDollars}."),
            ]);
        }

        $feeCents = min($rules['payout_fee_cents'], max(0, $amountCents - 100));
        $netCents = $amountCents - $feeCents;

        $wallet = $this->ledger->userWallet($seller->id);
        $this->ledger->systemWallet(Wallet::SYSTEM_PAYOUTS);

        /** @var Withdrawal $withdrawal */
        $withdrawal = DB::transaction(function () use ($seller, $wallet, $method, $amountCents, $feeCents, $netCents, $sellerNote) {
            /** @var Wallet $lockedWallet */
            $lockedWallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $this->ledger->settleMaturedEntriesForWallet($lockedWallet);

            $balances = $this->ledger->sellerBalances($seller->id);
            if ($balances['available_cents'] < $amountCents) {
                $availDollars = number_format($balances['available_cents'] / 100, 2);

                throw ValidationException::withMessages([
                    'amount_dollars' => __("Insufficient available balance (\${$availDollars} available to withdraw)."),
                ]);
            }

            /** @var Withdrawal $created */
            $created = Withdrawal::query()->create([
                'withdrawal_number' => Withdrawal::generateWithdrawalNumber(),
                'user_id' => $seller->id,
                'payout_method_id' => $method->id,
                'amount_cents' => $amountCents,
                'fee_cents' => $feeCents,
                'net_payout_cents' => $netCents,
                'currency' => 'USD',
                'payout_method_snapshot' => [
                    'id' => $method->id,
                    'type' => $method->type->value,
                    'type_label' => $method->type->label(),
                    'label' => $method->label,
                    'masked_account' => $method->masked_account,
                ],
                'status' => WithdrawalStatus::Pending,
                'seller_note' => $sellerNote !== null && trim($sellerNote) !== '' ? trim($sellerNote) : null,
            ]);

            $this->ledger->recordWithdrawalHold($created);

            return $created;
        });

        $seller->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Withdrawal Requested ({$withdrawal->withdrawal_number})",
            body: 'Your payout request of $'.number_format($amountCents / 100, 2).' has been queued for finance review.',
            actionUrl: route('seller.earnings.index', absolute: false),
            actionLabel: 'View Earnings',
            meta: ['withdrawal_id' => $withdrawal->id],
        ));

        return $withdrawal;
    }
}
