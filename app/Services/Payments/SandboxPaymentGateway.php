<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Str;

class SandboxPaymentGateway implements PaymentGateway
{
    public function driver(): string
    {
        return 'sandbox';
    }

    public function createCheckout(Order $order, Payment $payment, string $successUrl, string $cancelUrl): array
    {
        return [
            'session_id' => 'cs_sandbox_'.Str::random(24),
            'redirect_url' => route('orders.pay', $order),
        ];
    }

    public function refund(Payment $payment, int $amountCents, string $reason): array
    {
        return [
            'refund_id' => 're_sandbox_'.Str::random(24),
        ];
    }
}
