<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\EscrowLedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CaptureOrderPaymentAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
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
        return DB::transaction(function () use ($order, $payment, $providerPaymentId, $gatewayPayload) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status === PaymentStatus::Succeeded) {
                return $lockedOrder;
            }

            if ($lockedOrder->status !== OrderStatus::PendingPayment) {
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
    }
}
