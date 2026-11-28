<?php

namespace App\Actions\Payments;

use App\Actions\Billing\IssueInvoiceForPaymentAction;
use App\Actions\Orders\CaptureOrderPaymentAction;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\AuditLogger;
use App\Services\Contests\BidcoinService;
use App\Services\EscrowLedgerService;
use App\Services\Jobs\ConnectsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FulfillVerifiedPaymentAction
{
    public function __construct(
        private readonly CaptureOrderPaymentAction $captureOrder,
        private readonly BidcoinService $bidcoins,
        private readonly ConnectsService $connects,
        private readonly EscrowLedgerService $ledger,
        private readonly IssueInvoiceForPaymentAction $invoices,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Atomically and idempotently fulfill a verified payment (Order, Bidcoins, or Connects).
     * Shared by both signed Stripe Webhooks and Server-to-Server Stripe Return verification
     * so concurrent deliveries can NEVER double-credit a wallet or double-capture escrow.
     *
     * @param  array<string, mixed>  $verificationPayload
     * @return array{fulfilled: bool, already_fulfilled: bool, payment: Payment, summary: string}
     */
    public function execute(
        Payment $payment,
        string $providerPaymentId,
        ?int $verifiedAmountCents = null,
        ?string $verifiedCurrency = null,
        array $verificationPayload = [],
    ): array {
        if ($providerPaymentId === '') {
            throw new RuntimeException('Cannot fulfill payment without a verified provider payment reference.');
        }

        if ($verifiedAmountCents !== null && $verifiedAmountCents !== $payment->amount_cents) {
            throw new RuntimeException("Verified Stripe amount ({$verifiedAmountCents}) does not match expected amount ({$payment->amount_cents}).");
        }

        if ($verifiedCurrency !== null && strtolower($verifiedCurrency) !== strtolower($payment->currency)) {
            throw new RuntimeException("Verified Stripe currency ({$verifiedCurrency}) does not match expected currency ({$payment->currency}).");
        }

        if ($payment->purpose === 'order' || $payment->order_id !== null) {
            return $this->fulfillOrder($payment, $providerPaymentId, $verificationPayload);
        }

        if ($payment->purpose === 'bidcoins') {
            return $this->fulfillBidcoins($payment, $providerPaymentId, $verificationPayload);
        }

        if ($payment->purpose === 'connects') {
            return $this->fulfillConnects($payment, $providerPaymentId, $verificationPayload);
        }

        throw new RuntimeException("Unsupported payment purpose [{$payment->purpose}] for automatic fulfillment.");
    }

    /**
     * Transition a pending payment to Failed when Stripe Checkout expires or fails.
     * Never mutates an already succeeded payment.
     *
     * @param  array<string, mixed>  $failurePayload
     */
    public function markFailed(Payment $payment, string $reason, array $failurePayload = []): bool
    {
        return DB::transaction(function () use ($payment, $reason, $failurePayload): bool {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::Succeeded || $locked->status === PaymentStatus::Refunded) {
                return false;
            }

            $existingPayload = is_array($locked->payload) ? $locked->payload : [];
            $locked->forceFill([
                'status' => PaymentStatus::Failed,
                'payload' => [
                    ...$existingPayload,
                    'failure_reason' => $reason,
                    'failure_event' => $failurePayload,
                ],
            ])->save();

            return true;
        });
    }

    /**
     * @param  array<string, mixed>  $verificationPayload
     * @return array{fulfilled: bool, already_fulfilled: bool, payment: Payment, summary: string}
     */
    private function fulfillOrder(Payment $payment, string $providerPaymentId, array $verificationPayload): array
    {
        $order = $payment->order_id !== null ? Order::query()->find($payment->order_id) : null;
        if (! $order) {
            throw new RuntimeException("Order not found for payment #{$payment->id}.");
        }

        $wasAlreadyPaid = $payment->fresh()?->status === PaymentStatus::Succeeded;

        $this->captureOrder->execute($order, $payment, $providerPaymentId, $verificationPayload);

        /** @var Payment $freshPayment */
        $freshPayment = $payment->fresh();

        return [
            'fulfilled' => ! $wasAlreadyPaid,
            'already_fulfilled' => $wasAlreadyPaid,
            'payment' => $freshPayment,
            'summary' => "Order {$order->order_number} escrow captured via {$freshPayment->gateway}.",
        ];
    }

    /**
     * @param  array<string, mixed>  $verificationPayload
     * @return array{fulfilled: bool, already_fulfilled: bool, payment: Payment, summary: string}
     */
    private function fulfillBidcoins(Payment $payment, string $providerPaymentId, array $verificationPayload): array
    {
        $alreadyFulfilled = false;
        $creditedBidcoins = 0;
        $packLabel = 'Bidcoin Pack';

        /** @var Payment $updatedPayment */
        $updatedPayment = DB::transaction(function () use (
            $payment,
            $providerPaymentId,
            $verificationPayload,
            &$alreadyFulfilled,
            &$creditedBidcoins,
            &$packLabel,
        ): Payment {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::Succeeded) {
                $alreadyFulfilled = true;

                return $locked;
            }

            /** @var User $seller */
            $seller = User::query()->findOrFail($locked->buyer_id);
            $payload = is_array($locked->payload) ? $locked->payload : [];
            $packSnapshot = is_array($payload['pack'] ?? null) ? $payload['pack'] : null;

            if ($packSnapshot === null && is_string($payload['pack_key'] ?? null)) {
                $packSnapshot = $this->bidcoins->findPack($payload['pack_key']);
            }

            if (! is_array($packSnapshot)) {
                throw new RuntimeException("Missing server-authoritative Bidcoin pack snapshot on payment #{$locked->id}.");
            }

            $baseBidcoins = max(0, (int) ($packSnapshot['bidcoins'] ?? 0));
            $bonusBidcoins = max(0, (int) ($packSnapshot['bonus_bidcoins'] ?? 0));
            $totalBidcoins = max(0, (int) ($packSnapshot['total_bidcoins'] ?? ($baseBidcoins + $bonusBidcoins)));
            $packLabel = (string) ($packSnapshot['label'] ?? 'Bidcoin Pack');
            $packKey = (string) ($packSnapshot['key'] ?? 'custom');

            if ($totalBidcoins <= 0) {
                throw new RuntimeException("Invalid Bidcoin total on payment #{$locked->id}.");
            }

            $creditedBidcoins = $totalBidcoins;

            $locked->forceFill([
                'provider_payment_id' => $providerPaymentId,
                'status' => PaymentStatus::Succeeded,
                'paid_at' => CarbonImmutable::now(),
                'payload' => [
                    ...$payload,
                    'verification' => $verificationPayload,
                ],
            ])->save();

            $this->ledger->recordBidcoinPurchase($seller, $locked, $packLabel, $totalBidcoins);

            $this->bidcoins->credit(
                user: $seller,
                amount: $totalBidcoins,
                type: 'pack_purchase',
                description: "Purchased {$packLabel} ({$baseBidcoins} + {$bonusBidcoins} bonus Bidcoins) via Stripe",
                refType: Payment::class,
                refId: $locked->id,
                amountCents: $locked->amount_cents,
                meta: [
                    'pack_key' => $packKey,
                    'base_bidcoins' => $baseBidcoins,
                    'bonus_bidcoins' => $bonusBidcoins,
                    'gateway' => $locked->gateway,
                    'provider_payment_id' => $providerPaymentId,
                ],
            );

            $this->invoices->execute(
                payment: $locked,
                counterpartyId: null,
                subtotalCents: $locked->amount_cents,
                feeCents: 0,
                customLines: [
                    [
                        'description' => "Bidcoin Pack: {$packLabel} ({$totalBidcoins} Bidcoins)",
                        'qty' => 1,
                        'unit_cents' => $locked->amount_cents,
                        'total_cents' => $locked->amount_cents,
                    ],
                ],
            );

            return $locked;
        });

        if (! $alreadyFulfilled) {
            $seller = User::query()->find($updatedPayment->buyer_id);
            $seller?->notify(new MarketplaceAlert(
                category: 'orders',
                title: "{$creditedBidcoins} Bidcoins Credited",
                body: "Your verified Stripe payment for {$packLabel} ($".number_format($updatedPayment->amount_cents / 100, 2).') is complete.',
                actionUrl: route('seller.bidcoins.index', absolute: false),
                actionLabel: 'Open Bidcoin Wallet',
                meta: ['payment_id' => $updatedPayment->id, 'bidcoins' => $creditedBidcoins],
            ));

            $this->audit->log(
                action: 'payment.bidcoins_verified',
                summary: "Verified Stripe payment #{$updatedPayment->id} credited {$creditedBidcoins} Bidcoins to user #{$updatedPayment->buyer_id}",
                actor: $seller,
                auditable: $updatedPayment,
                metadata: [
                    'provider_payment_id' => $providerPaymentId,
                    'amount_cents' => $updatedPayment->amount_cents,
                    'bidcoins' => $creditedBidcoins,
                ],
            );
        }

        return [
            'fulfilled' => ! $alreadyFulfilled,
            'already_fulfilled' => $alreadyFulfilled,
            'payment' => $updatedPayment,
            'summary' => $alreadyFulfilled
                ? "Bidcoin payment #{$updatedPayment->id} was already credited."
                : "Credited {$creditedBidcoins} Bidcoins ({$packLabel}).",
        ];
    }

    /**
     * @param  array<string, mixed>  $verificationPayload
     * @return array{fulfilled: bool, already_fulfilled: bool, payment: Payment, summary: string}
     */
    private function fulfillConnects(Payment $payment, string $providerPaymentId, array $verificationPayload): array
    {
        $alreadyFulfilled = false;
        $creditedConnects = 0;
        $bundleLabel = 'Connects Bundle';

        /** @var Payment $updatedPayment */
        $updatedPayment = DB::transaction(function () use (
            $payment,
            $providerPaymentId,
            $verificationPayload,
            &$alreadyFulfilled,
            &$creditedConnects,
            &$bundleLabel,
        ): Payment {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::Succeeded) {
                $alreadyFulfilled = true;

                return $locked;
            }

            /** @var User $seller */
            $seller = User::query()->findOrFail($locked->buyer_id);
            $payload = is_array($locked->payload) ? $locked->payload : [];
            $bundleSnapshot = is_array($payload['bundle'] ?? null) ? $payload['bundle'] : null;

            if ($bundleSnapshot === null && is_string($payload['bundle_key'] ?? null)) {
                $bundleSnapshot = $this->connects->findBundle($payload['bundle_key']);
            }

            if (! is_array($bundleSnapshot)) {
                throw new RuntimeException("Missing server-authoritative Connects bundle snapshot on payment #{$locked->id}.");
            }

            $connectsCount = max(0, (int) ($bundleSnapshot['connects'] ?? 0));
            $bundleLabel = (string) ($bundleSnapshot['label'] ?? 'Connects Bundle');

            if ($connectsCount <= 0) {
                throw new RuntimeException("Invalid Connects count on payment #{$locked->id}.");
            }

            $creditedConnects = $connectsCount;

            $locked->forceFill([
                'provider_payment_id' => $providerPaymentId,
                'status' => PaymentStatus::Succeeded,
                'paid_at' => CarbonImmutable::now(),
                'payload' => [
                    ...$payload,
                    'verification' => $verificationPayload,
                ],
            ])->save();

            $this->ledger->recordConnectsPurchase($seller, $locked, $bundleLabel);

            $this->connects->credit(
                user: $seller,
                amount: $connectsCount,
                type: 'bundle_purchase',
                description: "Purchased {$bundleLabel} via Stripe",
                refType: Payment::class,
                refId: $locked->id,
            );

            $this->invoices->execute(
                payment: $locked,
                counterpartyId: null,
                subtotalCents: $locked->amount_cents,
                feeCents: 0,
                customLines: [
                    [
                        'description' => "Connects Bundle: {$bundleLabel} ({$connectsCount} Connects)",
                        'qty' => 1,
                        'unit_cents' => $locked->amount_cents,
                        'total_cents' => $locked->amount_cents,
                    ],
                ],
            );

            return $locked;
        });

        if (! $alreadyFulfilled) {
            $seller = User::query()->find($updatedPayment->buyer_id);
            $seller?->notify(new MarketplaceAlert(
                category: 'orders',
                title: "{$creditedConnects} Connects Credited",
                body: "Your verified Stripe payment for {$bundleLabel} ($".number_format($updatedPayment->amount_cents / 100, 2).') is complete.',
                actionUrl: route('seller.connects.index', absolute: false),
                actionLabel: 'Open Connects Wallet',
                meta: ['payment_id' => $updatedPayment->id, 'connects' => $creditedConnects],
            ));

            $this->audit->log(
                action: 'payment.connects_verified',
                summary: "Verified Stripe payment #{$updatedPayment->id} credited {$creditedConnects} Connects to user #{$updatedPayment->buyer_id}",
                actor: $seller,
                auditable: $updatedPayment,
                metadata: [
                    'provider_payment_id' => $providerPaymentId,
                    'amount_cents' => $updatedPayment->amount_cents,
                    'connects' => $creditedConnects,
                ],
            );
        }

        return [
            'fulfilled' => ! $alreadyFulfilled,
            'already_fulfilled' => $alreadyFulfilled,
            'payment' => $updatedPayment,
            'summary' => $alreadyFulfilled
                ? "Connects payment #{$updatedPayment->id} was already credited."
                : "Credited {$creditedConnects} Connects ({$bundleLabel}).",
        ];
    }
}
