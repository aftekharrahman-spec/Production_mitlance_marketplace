<?php

namespace App\Actions\Wallet;

use App\Enums\PayoutMethodType;
use App\Enums\WithdrawalStatus;
use App\Models\PayoutMethod;
use App\Models\User;
use App\Models\Withdrawal;
use App\Notifications\MarketplaceAlert;
use App\Services\AuditLogger;
use App\Services\EscrowLedgerService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\StripePaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ApproveAndPayWithdrawalAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
        private readonly PaymentGatewayManager $gateways,
        private readonly StripePaymentGateway $stripe,
        private readonly AuditLogger $audit,
    ) {}

    public function execute(
        Withdrawal $withdrawal,
        User $reviewer,
        ?string $providerReference = null,
        ?string $adminNote = null,
    ): Withdrawal {
        $executedViaStripe = false;

        /** @var Withdrawal $paid */
        $paid = DB::transaction(function () use ($withdrawal, $reviewer, $providerReference, $adminNote, &$executedViaStripe) {
            /** @var Withdrawal $locked */
            $locked = Withdrawal::query()
                ->with('payoutMethod')
                ->whereKey($withdrawal->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [WithdrawalStatus::Pending, WithdrawalStatus::Approved], true)) {
                throw ValidationException::withMessages([
                    'withdrawal' => __('This withdrawal has already reached a final status.'),
                ]);
            }

            $now = CarbonImmutable::now();
            $manualRef = $providerReference !== null && trim($providerReference) !== ''
                ? trim($providerReference)
                : null;

            $ref = $manualRef;

            // Official Stripe Connect live transfer when Stripe Connect payouts are active
            // and seller's payout method is a verified Stripe Connect Express account (`acct_...`).
            /** @var PayoutMethod|null $method */
            $method = $locked->payoutMethod;
            if (
                $ref === null
                && $this->gateways->isConnectPayoutsEnabled()
                && $method !== null
                && $method->type === PayoutMethodType::StripeConnect
                && $method->is_verified
            ) {
                $details = $method->details_encrypted;
                $stripeAccountId = (string) ($details['stripe_account_id'] ?? $details['identifier'] ?? '');

                if (str_starts_with($stripeAccountId, 'acct_')) {
                    try {
                        $transfer = $this->stripe->createTransfer(
                            destinationAccountId: $stripeAccountId,
                            amountCents: $locked->net_payout_cents,
                            currency: $locked->currency,
                            idempotencyKey: 'wd_'.$locked->id,
                            description: "Mitlance Seller Payout {$locked->withdrawal_number}",
                            metadata: [
                                'withdrawal_id' => (string) $locked->id,
                                'withdrawal_number' => $locked->withdrawal_number,
                                'seller_id' => (string) $locked->user_id,
                                'reviewer_id' => (string) $reviewer->id,
                            ],
                        );
                        $ref = $transfer['transfer_id'];
                        $executedViaStripe = true;
                    } catch (Throwable $e) {
                        throw ValidationException::withMessages([
                            'withdrawal' => $e->getMessage(),
                        ]);
                    }
                }
            }

            if ($ref === null) {
                $ref = 'po_'.Str::random(18);
            }

            $locked->forceFill([
                'status' => WithdrawalStatus::Paid,
                'provider_reference' => $ref,
                'admin_note' => $adminNote !== null && trim($adminNote) !== '' ? trim($adminNote) : $locked->admin_note,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $now,
                'paid_at' => $now,
            ])->save();

            $this->ledger->recordWithdrawalPaid($locked);

            return $locked;
        });

        $this->audit->log(
            action: $executedViaStripe ? 'withdrawal.stripe_transfer_paid' : 'withdrawal.paid',
            summary: ($executedViaStripe ? 'Stripe Connect Transfer ' : 'Manual payout ')."{$paid->withdrawal_number} ($".number_format($paid->net_payout_cents / 100, 2).") ref {$paid->provider_reference}",
            actor: $reviewer,
            auditable: $paid,
            metadata: [
                'withdrawal_number' => $paid->withdrawal_number,
                'net_payout_cents' => $paid->net_payout_cents,
                'provider_reference' => $paid->provider_reference,
                'stripe_connect_transfer' => $executedViaStripe,
            ],
        );

        $seller = User::query()->find($paid->user_id);
        $seller?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Payout Sent ({$paid->withdrawal_number})",
            body: '$'.number_format($paid->net_payout_cents / 100, 2)." was remitted to {$paid->payout_method_snapshot['label']}"
                .($executedViaStripe ? " via Stripe Connect ({$paid->provider_reference})." : '.'),
            actionUrl: route('seller.earnings.index', absolute: false),
            actionLabel: 'View Receipt',
            meta: ['withdrawal_id' => $paid->id, 'provider_reference' => $paid->provider_reference],
        ));

        return $paid;
    }
}
