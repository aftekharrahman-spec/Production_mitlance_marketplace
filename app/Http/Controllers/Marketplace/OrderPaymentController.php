<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Orders\CaptureOrderPaymentAction;
use App\Actions\Payments\FulfillVerifiedPaymentAction;
use App\Enums\GigMediaType;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\StripePaymentGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class OrderPaymentController extends Controller
{
    public function show(Order $order, PaymentGatewayManager $gateways): Response
    {
        Gate::authorize('pay', $order);

        $order->load([
            'seller:id,name,username,avatar_path',
            'gig.media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            'latestPayment',
        ]);

        $cover = $order->gig?->media->first();
        /** @var Payment|null $latestPayment */
        $latestPayment = $order->latestPayment;

        return Inertia::render('orders/pay', [
            'sandboxAllowed' => $gateways->isSandboxAllowed(),
            'order' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'gig_title' => $order->gig_title,
                'package_name' => $order->package_name,
                'package_tier' => $order->package_tier->value,
                'cover_url' => $cover?->url,
                'seller' => [
                    'name' => $order->seller->name,
                    'username' => $order->seller->username,
                ],
                'subtotal_cents' => $order->subtotal_cents,
                'buyer_fee_cents' => $order->buyer_fee_cents,
                'total_cents' => $order->total_cents,
                'currency' => $order->currency,
                'delivery_days' => $order->delivery_days,
                'has_requirements' => is_array($order->requirements_snapshot) && count($order->requirements_snapshot) > 0,
                'gateway' => $latestPayment !== null ? $latestPayment->gateway : 'sandbox',
            ],
        ]);
    }

    public function confirmSandbox(
        Request $request,
        Order $order,
        CaptureOrderPaymentAction $capture,
        PaymentGatewayManager $gateways,
    ): RedirectResponse {
        Gate::authorize('pay', $order);

        // Security invariant: NEVER allow sandbox confirmation when live/test Stripe is active
        abort_unless($gateways->isSandboxAllowed(), 403, 'Sandbox confirmation is disabled while Stripe is active.');

        /** @var Payment|null $payment */
        $payment = $order->latestPayment;

        if (! $payment || $payment->gateway !== 'sandbox') {
            return redirect()->route('orders.pay', $order)->with('error', __('Sandbox confirmation is unavailable for this payment method.'));
        }

        $updated = $capture->execute(
            order: $order,
            payment: $payment,
            providerPaymentId: 'pi_sandbox_'.Str::random(24),
            gatewayPayload: [
                'mode' => 'sandbox',
                'confirmed_by_ip' => $request->ip(),
            ],
        );

        $flash = $updated->status === OrderStatus::RequirementsPending
            ? __('Escrow payment captured! Please submit your project requirements below.')
            : __('Escrow payment captured! Your order is now in progress.');

        return redirect()->route('orders.show', $updated)->with('success', $flash);
    }

    public function returnFromGateway(
        Request $request,
        Order $order,
        StripePaymentGateway $stripe,
        FulfillVerifiedPaymentAction $fulfill,
    ): RedirectResponse {
        Gate::authorize('view', $order);

        $sessionId = trim((string) $request->query('session_id', ''));
        /** @var Payment|null $payment */
        $payment = $order->latestPayment;

        if ($order->status === OrderStatus::PendingPayment && $sessionId !== '' && $payment && $payment->gateway === 'stripe') {
            try {
                $session = $stripe->retrieveCheckoutSession($sessionId);
                if (($session['payment_status'] ?? null) === 'paid') {
                    /** @var array<string, mixed> $meta */
                    $meta = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
                    $metaOrderId = isset($meta['order_id']) ? (int) $meta['order_id'] : (int) ($session['client_reference_id'] ?? 0);

                    if ($metaOrderId === $order->id || $payment->provider_session_id === $sessionId) {
                        $rawIntent = $session['payment_intent'] ?? null;
                        $providerPaymentId = is_array($rawIntent)
                            ? (string) ($rawIntent['id'] ?? $sessionId)
                            : (string) ($rawIntent ?: $sessionId);

                        $verifiedAmount = is_numeric($session['amount_total'] ?? null) ? (int) $session['amount_total'] : -1;
                        $verifiedCurrency = is_string($session['currency'] ?? null) ? (string) $session['currency'] : '';

                        $fulfill->execute(
                            payment: $payment,
                            providerPaymentId: $providerPaymentId,
                            verifiedAmountCents: $verifiedAmount,
                            verifiedCurrency: $verifiedCurrency,
                            verificationPayload: [
                                'source' => 'stripe_order_return_verify',
                                'session_id' => $sessionId,
                            ],
                        );

                        $order->refresh();
                    }
                }
            } catch (Throwable) {
                // Fall through cleanly so the webhook can still complete confirmation if Stripe API was transiently unreachable
            }
        }

        if ($order->status === OrderStatus::PendingPayment) {
            return redirect()
                ->route('orders.show', $order)
                ->with('info', __('Your payment is being confirmed by the Stripe webhook. Refresh shortly if needed.'));
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('success', __('Payment verified and protected by Mitlance Escrow.'));
    }
}
