<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Orders\CaptureOrderPaymentAction;
use App\Enums\GigMediaType;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OrderPaymentController extends Controller
{
    public function show(Order $order): Response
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

    public function confirmSandbox(Request $request, Order $order, CaptureOrderPaymentAction $capture): RedirectResponse
    {
        Gate::authorize('pay', $order);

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

    public function returnFromGateway(Order $order): RedirectResponse
    {
        Gate::authorize('view', $order);

        if ($order->status === OrderStatus::PendingPayment) {
            return redirect()
                ->route('orders.show', $order)
                ->with('info', __('Your payment is being confirmed by the gateway webhook. Refresh shortly if needed.'));
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('success', __('Payment confirmed and protected by Hirely Escrow.'));
    }
}
