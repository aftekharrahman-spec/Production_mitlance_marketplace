<?php

namespace App\Actions\Orders;

use App\Actions\Billing\IssueInvoiceForPaymentAction;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\EscrowLedgerService;
use App\Services\Ranking\GigTelemetryService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CaptureOrderPaymentAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
        private readonly IssueInvoiceForPaymentAction $invoices,
    ) {}

    /**
     * Idempotently capture a payment into escrow and advance the order state machine.
     *
     * @param  array<string, mixed>  $gatewayPayload
     */
    public function execute(
        Order $order,
        Payment $payment,
        string $providerPaymentId,
        array $gatewayPayload = [],
    ): Order {
        $wasAlreadyPaid = false;

        /** @var Order $capturedOrder */
        $capturedOrder = DB::transaction(function () use ($order, $payment, $providerPaymentId, $gatewayPayload, &$wasAlreadyPaid) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status === PaymentStatus::Succeeded || $lockedOrder->status !== OrderStatus::PendingPayment) {
                $wasAlreadyPaid = true;

                return $lockedOrder;
            }

            $now = CarbonImmutable::now();

            $lockedPayment->forceFill([
                'provider_payment_id' => $providerPaymentId,
                'status' => PaymentStatus::Succeeded,
                'paid_at' => $now,
                'payload' => $gatewayPayload !== [] ? $gatewayPayload : $lockedPayment->payload,
            ])->save();

            $this->ledger->recordPaymentCapture($lockedOrder, $lockedPayment);
            $this->invoices->execute($lockedPayment);

            if ($lockedOrder->gig !== null) {
                app(GigTelemetryService::class)->recordOrderPlaced($lockedOrder->gig, $lockedOrder->seller_net_cents);
            }

            $hasRequirements = is_array($lockedOrder->requirements_snapshot) && count($lockedOrder->requirements_snapshot) > 0;

            if ($hasRequirements) {
                $lockedOrder->forceFill([
                    'status' => OrderStatus::RequirementsPending,
                    'paid_at' => $now,
                ])->save();

                $lockedOrder->recordEvent(
                    actorId: $lockedOrder->buyer_id,
                    type: 'payment_captured',
                    summary: 'Escrow payment captured. Waiting on buyer project requirements to start timer.',
                );

                return $lockedOrder;
            }

            $dueAt = $now->addDays($lockedOrder->delivery_days + $lockedOrder->extra_days);

            $lockedOrder->forceFill([
                'status' => OrderStatus::InProgress,
                'paid_at' => $now,
                'started_at' => $now,
                'due_at' => $dueAt,
            ])->save();

            $lockedOrder->gig()->increment('orders_count');

            $lockedOrder->recordEvent(
                actorId: $lockedOrder->buyer_id,
                type: 'payment_captured',
                summary: 'Escrow payment captured. Order timer started immediately.',
            );

            return $lockedOrder;
        });

        if (! $wasAlreadyPaid) {
            $seller = User::query()->find($capturedOrder->seller_id);
            $seller?->notify(new MarketplaceAlert(
                category: 'orders',
                title: "New Funded Order {$capturedOrder->order_number}",
                body: "Escrow payment has been captured for \"{$capturedOrder->gig_title}\".",
                actionUrl: route('orders.show', $capturedOrder, absolute: false),
                actionLabel: 'Open Order Workspace',
                meta: ['order_id' => $capturedOrder->id],
            ));
        }

        return $capturedOrder;
    }
}
