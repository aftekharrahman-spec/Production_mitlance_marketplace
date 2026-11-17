<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;

class PaymentGatewayManager
{
    public function __construct(
        private readonly SandboxPaymentGateway $sandbox,
        private readonly StripePaymentGateway $stripe,
    ) {}

    public function resolve(?string $preferredDriver = null): PaymentGateway
    {
        $driver = $preferredDriver ?? (string) config('services.stripe.driver', 'sandbox');

        if ($driver === 'stripe' && $this->isStripeConfigured()) {
            return $this->stripe;
        }

        return $this->sandbox;
    }

    public function isStripeConfigured(): bool
    {
        return (string) config('services.stripe.secret') !== '';
    }
}
