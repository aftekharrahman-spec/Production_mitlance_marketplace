<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Payments\FulfillVerifiedPaymentAction;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\StripePaymentGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class StripeCheckoutReturnController extends Controller
{
    public function handleReturn(
        Request $request,
        StripePaymentGateway $stripe,
        FulfillVerifiedPaymentAction $fulfill,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $sessionId = trim((string) $request->query('session_id', ''));

        if ($sessionId === '') {
            return redirect()->route('dashboard')->with('error', __('Missing Stripe checkout session identifier.'));
        }

        try {
            $session = $stripe->retrieveCheckoutSession($sessionId);
        } catch (Throwable $e) {
            return redirect()->route('dashboard')->with('error', __('Unable to verify Stripe payment right now: :msg', ['msg' => $e->getMessage()]));
        }

        /** @var array<string, mixed> $meta */
        $meta = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $metaPaymentId = isset($meta['payment_id']) ? (int) $meta['payment_id'] : 0;

        /** @var Payment|null $payment */
        $payment = Payment::query()->where('provider_session_id', $sessionId)->first()
            ?? ($metaPaymentId > 0 ? Payment::query()->find($metaPaymentId) : null);

        if (! $payment) {
            return redirect()->route('dashboard')->with('error', __('Payment record could not be located for this Stripe session.'));
        }

        // Strict ownership invariant: a user may NEVER verify or claim another user's payment.
        abort_unless($payment->buyer_id === $user->id, 403);

        $destination = $this->destinationRouteFor($payment);

        if (($session['payment_status'] ?? null) !== 'paid') {
            return redirect()->to($destination)->with(
                'info',
                __('Your Stripe payment is not marked as paid yet. Credits will be added automatically once Stripe confirms settlement.'),
            );
        }

        $rawIntent = $session['payment_intent'] ?? null;
        $providerPaymentId = is_array($rawIntent)
            ? (string) ($rawIntent['id'] ?? $sessionId)
            : (string) ($rawIntent ?: $sessionId);

        $verifiedAmount = is_numeric($session['amount_total'] ?? null) ? (int) $session['amount_total'] : -1;
        $verifiedCurrency = is_string($session['currency'] ?? null) ? (string) $session['currency'] : '';

        try {
            $result = $fulfill->execute(
                payment: $payment,
                providerPaymentId: $providerPaymentId,
                verifiedAmountCents: $verifiedAmount,
                verifiedCurrency: $verifiedCurrency,
                verificationPayload: [
                    'source' => 'stripe_return_server_verify',
                    'session_id' => $sessionId,
                    'payment_status' => 'paid',
                    'amount_total' => $verifiedAmount,
                    'currency' => $verifiedCurrency,
                ],
            );
        } catch (Throwable $e) {
            return redirect()->to($destination)->with('error', __('Payment verification rejected: :msg', ['msg' => $e->getMessage()]));
        }

        $message = match ($payment->purpose) {
            'bidcoins' => __('Stripe payment verified! Your Bidcoins have been added and your invoice is ready in Billing.'),
            'connects' => __('Stripe payment verified! Your Connects have been added and your invoice is ready in Billing.'),
            default => $result['summary'],
        };

        return redirect()->to($destination)->with('success', $message);
    }

    public function handleCancel(Request $request, FulfillVerifiedPaymentAction $fulfill): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $paymentId = (int) $request->query('payment', 0);

        $payment = $paymentId > 0
            ? Payment::query()->where('buyer_id', $user->id)->find($paymentId)
            : null;

        if ($payment && $payment->status === PaymentStatus::Pending) {
            $fulfill->markFailed($payment, 'Customer cancelled Stripe Checkout before completing payment.', [
                'source' => 'checkout_cancel_return',
            ]);
        }

        $destination = $payment ? $this->destinationRouteFor($payment) : route('dashboard');

        return redirect()->to($destination)->with('info', __('Stripe Checkout was cancelled. No charge was processed and no balance was changed.'));
    }

    private function destinationRouteFor(Payment $payment): string
    {
        return match ($payment->purpose) {
            'bidcoins' => route('seller.bidcoins.index'),
            'connects' => route('seller.connects.index'),
            'order' => $payment->order_id !== null ? route('orders.show', $payment->order_id) : route('orders.index'),
            default => route('billing.index'),
        };
    }
}
