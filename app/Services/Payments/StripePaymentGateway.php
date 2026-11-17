<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class StripePaymentGateway implements PaymentGateway
{
    public function driver(): string
    {
        return 'stripe';
    }

    public function createCheckout(Order $order, Payment $payment, string $successUrl, string $cancelUrl): array
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '') {
            throw new RuntimeException('Stripe secret key is not configured.');
        }

        $response = Http::withToken($secret)
            ->asForm()
            ->withHeaders(['Idempotency-Key' => $payment->idempotency_key])
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'client_reference_id' => (string) $order->id,
                'payment_intent_data[metadata][order_id]' => (string) $order->id,
                'payment_intent_data[metadata][payment_id]' => (string) $payment->id,
                'metadata[order_id]' => (string) $order->id,
                'metadata[payment_id]' => (string) $payment->id,
                'line_items[0][price_data][currency]' => strtolower($order->currency),
                'line_items[0][price_data][unit_amount]' => $order->total_cents,
                'line_items[0][price_data][product_data][name]' => "{$order->gig_title} ({$order->package_name})",
                'line_items[0][quantity]' => 1,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Unable to initialize Stripe Checkout Session.');
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();

        return [
            'session_id' => (string) ($body['id'] ?? ''),
            'redirect_url' => (string) ($body['url'] ?? $cancelUrl),
        ];
    }

    public function refund(Payment $payment, int $amountCents, string $reason): array
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '' || ! $payment->provider_payment_id) {
            throw new RuntimeException('Cannot issue Stripe refund without secret key and payment intent.');
        }

        $response = Http::withToken($secret)
            ->asForm()
            ->post('https://api.stripe.com/v1/refunds', [
                'payment_intent' => $payment->provider_payment_id,
                'amount' => $amountCents,
                'reason' => 'requested_by_customer',
                'metadata[order_id]' => (string) $payment->order_id,
                'metadata[note]' => $reason,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Stripe refund API call failed.');
        }

        return [
            'refund_id' => (string) ($response->json('id') ?? ''),
        ];
    }

    /**
     * Verify Stripe-Signature header (`t=...,v1=...`) and decode the JSON webhook payload.
     *
     * @return array<string, mixed>
     */
    public static function verifyWebhookPayload(string $rawBody, string $signatureHeader, string $webhookSecret): array
    {
        if ($webhookSecret === '' || $signatureHeader === '') {
            throw new RuntimeException('Missing Stripe webhook signature or secret.');
        }

        $parts = [];
        foreach (explode(',', $signatureHeader) as $segment) {
            $kv = explode('=', trim($segment), 2);
            if (count($kv) === 2) {
                $parts[$kv[0]] = $kv[1];
            }
        }

        $timestamp = isset($parts['t']) ? (int) $parts['t'] : 0;
        $signature = $parts['v1'] ?? '';

        if ($timestamp <= 0 || $signature === '' || abs(time() - $timestamp) > 300) {
            throw new RuntimeException('Invalid or expired Stripe webhook timestamp.');
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$rawBody}", $webhookSecret);
        if (! hash_equals($expected, $signature)) {
            throw new RuntimeException('Invalid Stripe webhook signature.');
        }

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode($rawBody, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Malformed Stripe webhook JSON payload.');
        }

        return $decoded;
    }
}
