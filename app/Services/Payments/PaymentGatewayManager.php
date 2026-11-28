<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Models\PlatformSetting;

class PaymentGatewayManager
{
    public function __construct(
        private readonly SandboxPaymentGateway $sandbox,
        private readonly StripePaymentGateway $stripe,
    ) {}

    /**
     * Resolve the active payment gateway.
     * Security invariant: when Stripe mode is active (`stripe_test` or `stripe_live`),
     * sandbox override is ALWAYS ignored so no buyer or seller can bypass Stripe verification.
     */
    public function resolve(?string $preferredDriver = null): PaymentGateway
    {
        if ($this->isStripeActive()) {
            return $this->stripe;
        }

        $driver = $preferredDriver ?? (string) config('services.stripe.driver', 'sandbox');

        if ($driver === 'stripe' && $this->isStripeConfigured()) {
            return $this->stripe;
        }

        return $this->sandbox;
    }

    public function mode(): string
    {
        $configuredMode = PlatformSetting::stripeSettings()['mode'];
        if ($configuredMode !== 'sandbox') {
            return $configuredMode;
        }

        if ((string) config('services.stripe.driver', 'sandbox') === 'stripe' && $this->isStripeConfigured()) {
            $secret = $this->secretKey();

            return $secret !== null && str_starts_with($secret, 'sk_live_') ? 'stripe_live' : 'stripe_test';
        }

        return 'sandbox';
    }

    public function isStripeConfigured(): bool
    {
        $secret = $this->secretKey();

        return $secret !== null && $secret !== '';
    }

    public function isStripeActive(): bool
    {
        $mode = $this->mode();

        return in_array($mode, ['stripe_test', 'stripe_live'], true) && $this->isStripeConfigured();
    }

    public function isLiveMode(): bool
    {
        if (! $this->isStripeActive()) {
            return false;
        }

        $secret = $this->secretKey();

        return $this->mode() === 'stripe_live' || ($secret !== null && str_starts_with($secret, 'sk_live_'));
    }

    public function isSandboxAllowed(): bool
    {
        return ! $this->isStripeActive();
    }

    public function isConnectPayoutsEnabled(): bool
    {
        return $this->isStripeActive() && PlatformSetting::stripeSettings()['connect_payouts_enabled'];
    }

    public function publishableKey(): ?string
    {
        return PlatformSetting::stripeSettings()['publishable_key'];
    }

    public function secretKey(): ?string
    {
        return PlatformSetting::decryptedStripeSecret();
    }

    public function webhookSecret(): ?string
    {
        return PlatformSetting::decryptedStripeWebhookSecret();
    }

    public function statementDescriptor(): string
    {
        return PlatformSetting::stripeSettings()['statement_descriptor'];
    }

    /**
     * Compact public payment gateway descriptor safe for buyer/seller Inertia pages.
     *
     * @return array{
     *     mode: string,
     *     is_stripe_active: bool,
     *     is_live_mode: bool,
     *     is_sandbox_allowed: bool,
     *     stripe_configured: bool,
     *     connect_payouts_enabled: bool,
     *     publishable_key: string|null
     * }
     */
    public function publicState(): array
    {
        return [
            'mode' => $this->mode(),
            'is_stripe_active' => $this->isStripeActive(),
            'is_live_mode' => $this->isLiveMode(),
            'is_sandbox_allowed' => $this->isSandboxAllowed(),
            'stripe_configured' => $this->isStripeConfigured(),
            'connect_payouts_enabled' => $this->isConnectPayoutsEnabled(),
            'publishable_key' => $this->publishableKey(),
        ];
    }
}
