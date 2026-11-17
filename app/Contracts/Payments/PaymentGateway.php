<?php

namespace App\Contracts\Payments;

use App\Models\Order;
use App\Models\Payment;

interface PaymentGateway
{
    public function driver(): string;

    /**
     * Initiate a payment session for an order.
     *
     * @return array{redirect_url: string, session_id: string}
     */
    public function createCheckout(Order $order, Payment $payment, string $successUrl, string $cancelUrl): array;

    /**
     * Refund a previously captured payment.
     *
     * @return array{refund_id: string}
     */
    public function refund(Payment $payment, int $amountCents, string $reason): array;
}
