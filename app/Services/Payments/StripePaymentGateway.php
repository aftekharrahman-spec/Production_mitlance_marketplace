<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class StripePaymentGateway implements PaymentGateway
{
    private const API_BASE = 'https://api.stripe.com/v1';

    public function driver(): string
    {
        return 'stripe';
    }

    public function createCheckout(Order $order, Payment $payment, string $successUrl, string $cancelUrl): array
    {
        $order->loadMissing('buyer:id,email');

        return $this->createPurposeCheckout(
            payment: $payment,
            itemName: "{$order->gig_title} ({$order->package_name})",
            itemDescription: "Mitlance Escrow Order {$order->order_number}",
            successUrl: $successUrl,
            cancelUrl: $cancelUrl,
            customerEmail: $order->buyer->email ?? null,
            extraMetadata: [
                'order_id' => (string) $order->id,
                'order_number' => $order->order_number,
                'purpose' => 'order',
            ],
            clientReferenceId: (string) $order->id,
        );
    }

    /**
     * Create an official Stripe Hosted Checkout Session for any marketplace purchase
     * (Orders, Bidcoin packs, Connects bundles, etc.).
     *
     * @param  array<string, string>  $extraMetadata
     * @return array{session_id: string, redirect_url: string}
     */
    public function createPurposeCheckout(
        Payment $payment,
        string $itemName,
        string $itemDescription,
        string $successUrl,
        string $cancelUrl,
        ?string $customerEmail = null,
        array $extraMetadata = [],
        ?string $clientReferenceId = null,
    ): array {
        $secret = $this->requireSecretKey();
        $descriptor = PlatformSetting::stripeSettings()['statement_descriptor'];

        $payload = [
            'mode' => 'payment',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => $clientReferenceId ?? (string) $payment->id,
            'payment_intent_data[metadata][payment_id]' => (string) $payment->id,
            'payment_intent_data[metadata][purpose]' => $payment->purpose,
            'payment_intent_data[metadata][buyer_id]' => (string) $payment->buyer_id,
            'metadata[payment_id]' => (string) $payment->id,
            'metadata[purpose]' => $payment->purpose,
            'metadata[buyer_id]' => (string) $payment->buyer_id,
            'line_items[0][price_data][currency]' => strtolower($payment->currency),
            'line_items[0][price_data][unit_amount]' => $payment->amount_cents,
            'line_items[0][price_data][product_data][name]' => substr($itemName, 0, 120),
            'line_items[0][price_data][product_data][description]' => substr($itemDescription, 0, 250),
            'line_items[0][quantity]' => 1,
        ];

        if ($descriptor !== '') {
            $payload['payment_intent_data[statement_descriptor_suffix]'] = substr($descriptor, 0, 22);
        }

        if ($customerEmail !== null && $customerEmail !== '') {
            $payload['customer_email'] = $customerEmail;
        }

        foreach ($extraMetadata as $key => $val) {
            $payload["metadata[{$key}]"] = $val;
            $payload["payment_intent_data[metadata][{$key}]"] = $val;
        }

        $response = Http::withToken($secret)
            ->timeout(20)
            ->asForm()
            ->withHeaders(['Idempotency-Key' => $payment->idempotency_key])
            ->post(self::API_BASE.'/checkout/sessions', $payload);

        if ($response->failed()) {
            $stripeMsg = (string) ($response->json('error.message') ?? 'Stripe API returned HTTP '.$response->status());
            throw new RuntimeException('Unable to initialize Stripe Checkout Session: '.$stripeMsg);
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();
        $sessionId = (string) ($body['id'] ?? '');
        $redirectUrl = (string) ($body['url'] ?? '');

        if ($sessionId === '' || $redirectUrl === '') {
            throw new RuntimeException('Stripe Checkout Session did not return a valid session ID or hosted URL.');
        }

        return [
            'session_id' => $sessionId,
            'redirect_url' => $redirectUrl,
        ];
    }

    /**
     * Server-to-server retrieval of a Stripe Checkout Session to verify live payment status.
     *
     * @return array<string, mixed>
     */
    public function retrieveCheckoutSession(string $sessionId): array
    {
        $secret = $this->requireSecretKey();

        $response = Http::withToken($secret)
            ->timeout(20)
            ->get(self::API_BASE.'/checkout/sessions/'.urlencode($sessionId), [
                'expand' => ['payment_intent'],
            ]);

        if ($response->failed()) {
            $stripeMsg = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());
            throw new RuntimeException('Unable to verify Stripe Checkout Session: '.$stripeMsg);
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();

        return $body;
    }

    public function refund(Payment $payment, int $amountCents, string $reason): array
    {
        $secret = $this->requireSecretKey();
        if (! $payment->provider_payment_id) {
            throw new RuntimeException('Cannot issue Stripe refund without a recorded payment intent.');
        }

        $response = Http::withToken($secret)
            ->timeout(20)
            ->asForm()
            ->withHeaders(['Idempotency-Key' => 'ref_'.$payment->id.'_'.$amountCents])
            ->post(self::API_BASE.'/refunds', [
                'payment_intent' => $payment->provider_payment_id,
                'amount' => $amountCents,
                'reason' => 'requested_by_customer',
                'metadata[order_id]' => (string) ($payment->order_id ?? ''),
                'metadata[payment_id]' => (string) $payment->id,
                'metadata[note]' => substr($reason, 0, 200),
            ]);

        if ($response->failed()) {
            $stripeMsg = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());
            throw new RuntimeException('Stripe refund API call failed: '.$stripeMsg);
        }

        return [
            'refund_id' => (string) ($response->json('id') ?? ''),
        ];
    }

    /**
     * Verify Super Admin's Stripe secret key live against Stripe /v1/account and /v1/balance.
     *
     * @return array{
     *     account_id: string,
     *     business_name: string,
     *     email: string|null,
     *     country: string|null,
     *     default_currency: string,
     *     charges_enabled: bool,
     *     payouts_enabled: bool,
     *     livemode: bool,
     *     available_usd_cents: int,
     *     pending_usd_cents: int
     * }
     */
    public function testConnection(?string $overrideSecret = null): array
    {
        $secret = $overrideSecret !== null && trim($overrideSecret) !== ''
            ? trim($overrideSecret)
            : $this->requireSecretKey();

        $accountResp = Http::withToken($secret)->timeout(15)->get(self::API_BASE.'/account');
        if ($accountResp->failed()) {
            $stripeMsg = (string) ($accountResp->json('error.message') ?? 'HTTP '.$accountResp->status());
            throw new RuntimeException('Stripe authentication failed: '.$stripeMsg);
        }

        /** @var array<string, mixed> $acct */
        $acct = $accountResp->json();

        $balanceResp = Http::withToken($secret)->timeout(15)->get(self::API_BASE.'/balance');
        $availableUsd = 0;
        $pendingUsd = 0;
        $livemode = str_starts_with($secret, 'sk_live_');

        if ($balanceResp->successful()) {
            /** @var array<string, mixed> $bal */
            $bal = $balanceResp->json();
            if (array_key_exists('livemode', $bal)) {
                $livemode = (bool) $bal['livemode'];
            }
            foreach ((array) ($bal['available'] ?? []) as $row) {
                if (is_array($row) && strtolower((string) ($row['currency'] ?? '')) === 'usd') {
                    $availableUsd += (int) ($row['amount'] ?? 0);
                }
            }
            foreach ((array) ($bal['pending'] ?? []) as $row) {
                if (is_array($row) && strtolower((string) ($row['currency'] ?? '')) === 'usd') {
                    $pendingUsd += (int) ($row['amount'] ?? 0);
                }
            }
        }

        $businessProfile = is_array($acct['business_profile'] ?? null) ? $acct['business_profile'] : [];
        $settingsDash = is_array($acct['settings']['dashboard'] ?? null) ? $acct['settings']['dashboard'] : [];
        $businessName = (string) ($businessProfile['name'] ?? $settingsDash['display_name'] ?? $acct['email'] ?? 'Connected Stripe Account');

        return [
            'account_id' => (string) ($acct['id'] ?? ''),
            'business_name' => $businessName,
            'email' => is_string($acct['email'] ?? null) ? $acct['email'] : null,
            'country' => is_string($acct['country'] ?? null) ? strtoupper($acct['country']) : null,
            'default_currency' => strtoupper((string) ($acct['default_currency'] ?? 'USD')),
            'charges_enabled' => (bool) ($acct['charges_enabled'] ?? false),
            'payouts_enabled' => (bool) ($acct['payouts_enabled'] ?? false),
            'livemode' => $livemode,
            'available_usd_cents' => $availableUsd,
            'pending_usd_cents' => $pendingUsd,
        ];
    }

    /**
     * Create a Stripe Connect Express connected account for a seller partner.
     *
     * @return array{account_id: string, payouts_enabled: bool, details_submitted: bool}
     */
    public function createConnectExpressAccount(User $seller, ?string $countryCode = null): array
    {
        $secret = $this->requireSecretKey();
        $defaultCountry = PlatformSetting::stripeSettings()['connect_default_country'];
        $country = strtoupper(trim((string) ($countryCode ?: $seller->country_code ?: $defaultCountry)));
        if (! preg_match('/^[A-Z]{2}$/', $country)) {
            $country = $defaultCountry;
        }

        $response = Http::withToken($secret)
            ->timeout(20)
            ->asForm()
            ->withHeaders(['Idempotency-Key' => 'acct_seller_'.$seller->id.'_'.date('YmdH')])
            ->post(self::API_BASE.'/accounts', [
                'type' => 'express',
                'country' => $country,
                'email' => $seller->email,
                'capabilities[transfers][requested]' => 'true',
                'business_type' => 'individual',
                'metadata[user_id]' => (string) $seller->id,
                'metadata[username]' => (string) ($seller->username ?? ''),
            ]);

        if ($response->failed()) {
            $stripeMsg = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());
            throw new RuntimeException('Unable to create Stripe Connect Express account: '.$stripeMsg);
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();
        $accountId = (string) ($body['id'] ?? '');
        if ($accountId === '') {
            throw new RuntimeException('Stripe Connect did not return a valid account ID.');
        }

        return [
            'account_id' => $accountId,
            'payouts_enabled' => (bool) ($body['payouts_enabled'] ?? false),
            'details_submitted' => (bool) ($body['details_submitted'] ?? false),
        ];
    }

    /**
     * Generate a Stripe Hosted Account Onboarding Link for a seller partner.
     */
    public function createAccountOnboardingLink(string $accountId, string $refreshUrl, string $returnUrl): string
    {
        $secret = $this->requireSecretKey();

        $response = Http::withToken($secret)
            ->timeout(20)
            ->asForm()
            ->post(self::API_BASE.'/account_links', [
                'account' => $accountId,
                'refresh_url' => $refreshUrl,
                'return_url' => $returnUrl,
                'type' => 'account_onboarding',
            ]);

        if ($response->failed()) {
            $stripeMsg = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());
            throw new RuntimeException('Unable to generate Stripe Connect onboarding link: '.$stripeMsg);
        }

        $url = (string) ($response->json('url') ?? '');
        if ($url === '') {
            throw new RuntimeException('Stripe Connect did not return an onboarding URL.');
        }

        return $url;
    }

    /**
     * Retrieve a Stripe Connect Express account to inspect KYC & payouts_enabled status.
     *
     * @return array{account_id: string, payouts_enabled: bool, charges_enabled: bool, details_submitted: bool, country: string|null}
     */
    public function retrieveConnectAccount(string $accountId): array
    {
        $secret = $this->requireSecretKey();

        $response = Http::withToken($secret)
            ->timeout(20)
            ->get(self::API_BASE.'/accounts/'.urlencode($accountId));

        if ($response->failed()) {
            $stripeMsg = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());
            throw new RuntimeException('Unable to verify Stripe Connect account: '.$stripeMsg);
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();

        return [
            'account_id' => (string) ($body['id'] ?? $accountId),
            'payouts_enabled' => (bool) ($body['payouts_enabled'] ?? false),
            'charges_enabled' => (bool) ($body['charges_enabled'] ?? false),
            'details_submitted' => (bool) ($body['details_submitted'] ?? false),
            'country' => is_string($body['country'] ?? null) ? strtoupper($body['country']) : null,
        ];
    }

    /**
     * Execute a real Stripe Connect Transfer from the platform Stripe account to a verified seller's connected account.
     *
     * @param  array<string, string>  $metadata
     * @return array{transfer_id: string, amount_cents: int, currency: string}
     */
    public function createTransfer(
        string $destinationAccountId,
        int $amountCents,
        string $currency,
        string $idempotencyKey,
        string $description,
        array $metadata = [],
    ): array {
        $secret = $this->requireSecretKey();

        $payload = [
            'amount' => $amountCents,
            'currency' => strtolower($currency),
            'destination' => $destinationAccountId,
            'description' => substr($description, 0, 200),
        ];

        foreach ($metadata as $key => $val) {
            $payload["metadata[{$key}]"] = $val;
        }

        $response = Http::withToken($secret)
            ->timeout(25)
            ->asForm()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post(self::API_BASE.'/transfers', $payload);

        if ($response->failed()) {
            $stripeMsg = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());
            throw new RuntimeException('Stripe Connect Transfer failed: '.$stripeMsg);
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();
        $transferId = (string) ($body['id'] ?? '');
        if ($transferId === '') {
            throw new RuntimeException('Stripe Transfer response did not contain a transfer ID.');
        }

        return [
            'transfer_id' => $transferId,
            'amount_cents' => (int) ($body['amount'] ?? $amountCents),
            'currency' => strtoupper((string) ($body['currency'] ?? $currency)),
        ];
    }

    /**
     * Verify Stripe-Signature header (`t=...,v1=...`) including multi-v1 rotation support
     * and decode the JSON webhook payload.
     *
     * @return array<string, mixed>
     */
    public static function verifyWebhookPayload(string $rawBody, string $signatureHeader, string $webhookSecret): array
    {
        if ($webhookSecret === '' || $signatureHeader === '') {
            throw new RuntimeException('Missing Stripe webhook signature or secret.');
        }

        $timestamp = 0;
        $v1Signatures = [];
        foreach (explode(',', $signatureHeader) as $segment) {
            $kv = explode('=', trim($segment), 2);
            if (count($kv) !== 2) {
                continue;
            }
            if ($kv[0] === 't') {
                $timestamp = (int) $kv[1];
            } elseif ($kv[0] === 'v1' && $kv[1] !== '') {
                $v1Signatures[] = $kv[1];
            }
        }

        if ($timestamp <= 0 || $v1Signatures === [] || abs(time() - $timestamp) > 300) {
            throw new RuntimeException('Invalid or expired Stripe webhook timestamp.');
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$rawBody}", $webhookSecret);
        $matched = false;
        foreach ($v1Signatures as $candidate) {
            if (hash_equals($expected, $candidate)) {
                $matched = true;
                break;
            }
        }

        if (! $matched) {
            throw new RuntimeException('Invalid Stripe webhook signature.');
        }

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode($rawBody, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Malformed Stripe webhook JSON payload.');
        }

        return $decoded;
    }

    private function requireSecretKey(): string
    {
        $secret = PlatformSetting::decryptedStripeSecret();
        if ($secret === null || $secret === '') {
            throw new RuntimeException('Stripe secret key is not configured.');
        }

        return $secret;
    }
}
