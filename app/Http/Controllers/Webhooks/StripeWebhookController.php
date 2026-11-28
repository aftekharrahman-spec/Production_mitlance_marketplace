<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\Payments\FulfillVerifiedPaymentAction;
use App\Enums\PaymentStatus;
use App\Enums\PayoutMethodType;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PayoutMethod;
use App\Models\StripeWebhookEvent;
use App\Services\AuditLogger;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\StripePaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class StripeWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        PaymentGatewayManager $gateways,
        FulfillVerifiedPaymentAction $fulfill,
        AuditLogger $audit,
    ): JsonResponse {
        $secret = (string) ($gateways->webhookSecret() ?? '');
        $signature = (string) $request->header('Stripe-Signature', '');

        try {
            $event = StripePaymentGateway::verifyWebhookPayload($request->getContent(), $signature, $secret);
        } catch (Throwable) {
            return response()->json(['error' => 'Invalid webhook signature'], 400);
        }

        $eventId = trim((string) ($event['id'] ?? ''));
        $eventType = trim((string) ($event['type'] ?? 'unknown'));

        /** @var array<string, mixed> $object */
        $object = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];

        // Atomic replay deduplication by Stripe event ID
        $webhookRecord = null;
        if ($eventId !== '') {
            $existing = StripeWebhookEvent::query()->where('event_id', $eventId)->first();
            if ($existing !== null && $existing->status === 'processed') {
                return response()->json(['received' => true, 'duplicate' => true]);
            }

            if ($existing === null) {
                try {
                    $webhookRecord = StripeWebhookEvent::query()->create([
                        'event_id' => $eventId,
                        'event_type' => $eventType,
                        'status' => 'processing',
                        'payload' => [
                            'object_id' => $object['id'] ?? null,
                            'payment_status' => $object['payment_status'] ?? null,
                            'amount_total' => $object['amount_total'] ?? null,
                            'currency' => $object['currency'] ?? null,
                            'livemode' => $event['livemode'] ?? null,
                        ],
                    ]);
                } catch (QueryException) {
                    return response()->json(['received' => true, 'duplicate' => true]);
                }
            } else {
                $webhookRecord = $existing;
            }
        }

        try {
            $outcome = match ($eventType) {
                'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $this->handleCheckoutSessionPaid($object, $event, $fulfill),
                'checkout.session.expired', 'payment_intent.payment_failed' => $this->handlePaymentFailure($object, $eventType, $fulfill),
                'charge.refunded' => $this->handleChargeRefunded($object, $audit),
                'account.updated' => $this->handleConnectAccountUpdated($object, $audit),
                default => [
                    'status' => 'ignored',
                    'payment_id' => null,
                    'summary' => "Unhandled Stripe event type [{$eventType}].",
                    'http_status' => 200,
                ],
            };

            if ($webhookRecord !== null) {
                $webhookRecord->forceFill([
                    'status' => $outcome['status'],
                    'payment_id' => $outcome['payment_id'],
                    'summary' => $outcome['summary'],
                    'error_message' => $outcome['error'] ?? null,
                    'processed_at' => CarbonImmutable::now(),
                ])->save();
            }

            return response()->json([
                'received' => true,
                'status' => $outcome['status'],
            ], $outcome['http_status']);
        } catch (Throwable $e) {
            if ($webhookRecord !== null) {
                $webhookRecord->forceFill([
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                    'processed_at' => CarbonImmutable::now(),
                ])->save();
            }

            return response()->json([
                'received' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * @param  array<string, mixed>  $session
     * @param  array<string, mixed>  $event
     * @return array{status: string, payment_id: int|null, summary: string, http_status: int, error?: string}
     */
    private function handleCheckoutSessionPaid(
        array $session,
        array $event,
        FulfillVerifiedPaymentAction $fulfill,
    ): array {
        // Security invariant: if Stripe explicitly reports payment_status !== 'paid' (e.g. async bank debit pending),
        // NEVER credit until checkout.session.async_payment_succeeded arrives with 'paid'.
        if (array_key_exists('payment_status', $session) && (string) $session['payment_status'] !== 'paid') {
            return [
                'status' => 'ignored',
                'payment_id' => null,
                'summary' => 'Session payment_status is '.((string) $session['payment_status']).'; awaiting paid settlement.',
                'http_status' => 200,
            ];
        }

        $payment = $this->resolvePaymentFromSession($session);
        if (! $payment) {
            return [
                'status' => 'ignored',
                'payment_id' => null,
                'summary' => 'No matching local Payment found for Stripe Checkout Session.',
                'http_status' => 200,
            ];
        }

        $rawIntent = $session['payment_intent'] ?? null;
        $providerPaymentId = is_array($rawIntent)
            ? (string) ($rawIntent['id'] ?? ($session['id'] ?? ''))
            : (string) ($rawIntent ?: ($session['id'] ?? ''));

        $verifiedAmount = array_key_exists('amount_total', $session) && is_numeric($session['amount_total'])
            ? (int) $session['amount_total']
            : null;
        $verifiedCurrency = is_string($session['currency'] ?? null) && $session['currency'] !== ''
            ? (string) $session['currency']
            : null;

        $result = $fulfill->execute(
            payment: $payment,
            providerPaymentId: $providerPaymentId,
            verifiedAmountCents: $verifiedAmount,
            verifiedCurrency: $verifiedCurrency,
            verificationPayload: [
                'source' => 'stripe_webhook',
                'event_id' => $event['id'] ?? null,
                'event_type' => $event['type'] ?? null,
                'session_id' => $session['id'] ?? null,
                'payment_status' => $session['payment_status'] ?? 'paid',
            ],
        );

        return [
            'status' => 'processed',
            'payment_id' => $payment->id,
            'summary' => $result['summary'],
            'http_status' => 200,
        ];
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array{status: string, payment_id: int|null, summary: string, http_status: int}
     */
    private function handlePaymentFailure(
        array $object,
        string $eventType,
        FulfillVerifiedPaymentAction $fulfill,
    ): array {
        $payment = $this->resolvePaymentFromSession($object);
        if (! $payment && is_string($object['id'] ?? null)) {
            $payment = Payment::query()->where('provider_payment_id', $object['id'])->first();
        }

        if (! $payment) {
            return [
                'status' => 'ignored',
                'payment_id' => null,
                'summary' => "No pending payment found for {$eventType}.",
                'http_status' => 200,
            ];
        }

        $reason = (string) ($object['last_payment_error']['message'] ?? "Stripe reported {$eventType}");
        $changed = $fulfill->markFailed($payment, $reason, ['event_type' => $eventType, 'object_id' => $object['id'] ?? null]);

        return [
            'status' => $changed ? 'processed' : 'ignored',
            'payment_id' => $payment->id,
            'summary' => $changed
                ? "Marked payment #{$payment->id} as failed ({$eventType})."
                : "Payment #{$payment->id} already finalized; failure event ignored.",
            'http_status' => 200,
        ];
    }

    /**
     * @param  array<string, mixed>  $charge
     * @return array{status: string, payment_id: int|null, summary: string, http_status: int}
     */
    private function handleChargeRefunded(array $charge, AuditLogger $audit): array
    {
        $paymentIntentId = is_string($charge['payment_intent'] ?? null) ? $charge['payment_intent'] : '';
        $payment = $paymentIntentId !== ''
            ? Payment::query()->where('provider_payment_id', $paymentIntentId)->first()
            : null;

        if (! $payment) {
            return [
                'status' => 'ignored',
                'payment_id' => null,
                'summary' => 'No matching payment found for charge.refunded webhook.',
                'http_status' => 200,
            ];
        }

        $refundedCents = max(0, min($payment->amount_cents, (int) ($charge['amount_refunded'] ?? 0)));
        $nextStatus = $refundedCents >= $payment->amount_cents
            ? PaymentStatus::Refunded
            : PaymentStatus::PartiallyRefunded;

        $payment->forceFill([
            'refunded_cents' => $refundedCents,
            'status' => $nextStatus,
            'refunded_at' => CarbonImmutable::now(),
        ])->save();

        $audit->log(
            action: 'payment.stripe_refund_synced',
            summary: 'Stripe webhook synced refund ($'.number_format($refundedCents / 100, 2).") on payment #{$payment->id}",
            auditable: $payment,
            metadata: ['payment_intent' => $paymentIntentId, 'refunded_cents' => $refundedCents],
        );

        return [
            'status' => 'processed',
            'payment_id' => $payment->id,
            'summary' => "Synced Stripe refund ({$refundedCents} cents) on payment #{$payment->id}.",
            'http_status' => 200,
        ];
    }

    /**
     * @param  array<string, mixed>  $account
     * @return array{status: string, payment_id: int|null, summary: string, http_status: int}
     */
    private function handleConnectAccountUpdated(array $account, AuditLogger $audit): array
    {
        $accountId = is_string($account['id'] ?? null) ? trim($account['id']) : '';
        if ($accountId === '') {
            return [
                'status' => 'ignored',
                'payment_id' => null,
                'summary' => 'Stripe account.updated event missing account ID.',
                'http_status' => 200,
            ];
        }

        $payoutsEnabled = (bool) ($account['payouts_enabled'] ?? false);
        $matched = null;

        $methods = PayoutMethod::query()
            ->where('type', PayoutMethodType::StripeConnect->value)
            ->get();

        foreach ($methods as $method) {
            $details = $method->details_encrypted;
            $storedId = (string) ($details['stripe_account_id'] ?? $details['identifier'] ?? '');
            if ($storedId === $accountId) {
                $matched = $method;
                break;
            }
        }

        if (! $matched) {
            return [
                'status' => 'ignored',
                'payment_id' => null,
                'summary' => "No seller PayoutMethod linked to Connect account {$accountId}.",
                'http_status' => 200,
            ];
        }

        $matched->forceFill(['is_verified' => $payoutsEnabled])->save();

        $audit->log(
            action: 'payout_method.stripe_connect_synced',
            summary: "Synced Stripe Connect account {$accountId} verification status (payouts_enabled=".($payoutsEnabled ? 'true' : 'false').')',
            auditable: $matched,
            metadata: ['stripe_account_id' => $accountId, 'payouts_enabled' => $payoutsEnabled],
        );

        return [
            'status' => 'processed',
            'payment_id' => null,
            'summary' => "Updated Stripe Connect {$accountId} payouts_enabled=".($payoutsEnabled ? 'true' : 'false').'.',
            'http_status' => 200,
        ];
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function resolvePaymentFromSession(array $session): ?Payment
    {
        /** @var array<string, mixed> $meta */
        $meta = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $paymentId = isset($meta['payment_id']) ? (int) $meta['payment_id'] : 0;

        if ($paymentId > 0) {
            $found = Payment::query()->find($paymentId);
            if ($found !== null) {
                return $found;
            }
        }

        $sessionId = is_string($session['id'] ?? null) ? trim($session['id']) : '';
        if ($sessionId !== '') {
            $found = Payment::query()->where('provider_session_id', $sessionId)->first();
            if ($found !== null) {
                return $found;
            }
        }

        $orderId = isset($meta['order_id']) ? (int) $meta['order_id'] : (int) ($session['client_reference_id'] ?? 0);
        if ($orderId > 0) {
            $order = Order::query()->find($orderId);

            return $order?->latestPayment;
        }

        return null;
    }
}
