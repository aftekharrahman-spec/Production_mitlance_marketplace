<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\Orders\CaptureOrderPaymentAction;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\StripePaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, CaptureOrderPaymentAction $capture): JsonResponse
    {
        $secret = (string) config('services.stripe.webhook_secret');
        $signature = (string) $request->header('Stripe-Signature', '');

        try {
            $event = StripePaymentGateway::verifyWebhookPayload($request->getContent(), $signature, $secret);
        } catch (Throwable) {
            return response()->json(['error' => 'Invalid webhook signature'], 400);
        }

        if (($event['type'] ?? null) === 'checkout.session.completed') {
            /** @var array<string, mixed> $session */
            $session = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];
            /** @var array<string, mixed> $meta */
            $meta = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];

            $orderId = isset($meta['order_id']) ? (int) $meta['order_id'] : (int) ($session['client_reference_id'] ?? 0);
            $paymentId = isset($meta['payment_id']) ? (int) $meta['payment_id'] : 0;
            $paymentIntentId = (string) ($session['payment_intent'] ?? $session['id'] ?? '');

            $order = $orderId > 0 ? Order::query()->find($orderId) : null;
            $payment = $paymentId > 0
                ? Payment::query()->where('order_id', $orderId)->find($paymentId)
                : ($order ? $order->latestPayment : null);

            if ($order && $payment && $paymentIntentId !== '') {
                $capture->execute($order, $payment, $paymentIntentId, $event);
            }
        }

        return response()->json(['received' => true]);
    }
}
