<?php

namespace App\Actions\Orders;

use App\Actions\Billing\IssueInvoiceForPaymentAction;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\EscrowLedgerService;
use App\Services\Payments\PaymentGatewayManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelOrderAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
        private readonly PaymentGatewayManager $gateways,
        private readonly IssueInvoiceForPaymentAction $invoices,
    ) {}

    public function execute(Order $order, ?int $actorId, string $reason): Order
    {
        return DB::transaction(function () use ($order, $actorId, $reason) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                throw ValidationException::withMessages([
                    'order' => __('This order has already reached a final status.'),
                ]);
            }

            /** @var Payment|null $capturedPayment */
            $capturedPayment = $locked->payments()
                ->where('status', PaymentStatus::Succeeded->value)
                ->lockForUpdate()
                ->first();

            $now = CarbonImmutable::now();

            if ($capturedPayment) {
                $gateway = $this->gateways->resolve($capturedPayment->gateway);
                $refund = $gateway->refund($capturedPayment, $capturedPayment->amount_cents, $reason);

                $payload = $capturedPayment->payload ?? [];
                $payload['refund'] = $refund;

                $capturedPayment->forceFill([
                    'status' => PaymentStatus::Refunded,
                    'refunded_cents' => $capturedPayment->amount_cents,
                    'refunded_at' => $now,
                    'payload' => $payload,
                ])->save();

                $this->ledger->recordEscrowRefund($locked, $capturedPayment);
                $this->invoices->markRefundedForPayment($capturedPayment);
            }

            $locked->forceFill([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => $now,
                'cancellation_reason' => trim($reason),
                'auto_complete_at' => null,
            ])->save();

            $locked->recordEvent(
                actorId: $actorId,
                type: 'order_cancelled',
                summary: $capturedPayment
                    ? 'Order cancelled and full escrow amount refunded to buyer.'
                    : 'Unpaid order cancelled before payment capture.',
                meta: ['reason' => trim($reason)],
            );

            return $locked;
        });
    }
}
