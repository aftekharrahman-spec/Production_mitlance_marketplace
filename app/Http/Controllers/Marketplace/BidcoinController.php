<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\BidcoinTransaction;
use App\Models\Payment;
use App\Models\User;
use App\Services\Contests\BidcoinService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\StripePaymentGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

class BidcoinController extends Controller
{
    public function index(
        Request $request,
        BidcoinService $bidcoins,
        PaymentGatewayManager $gateways,
    ): Response {
        /** @var User $seller */
        $seller = $request->user();

        $transactions = $seller->bidcoinTransactions()->paginate(20);
        $pendingCheckouts = Payment::query()
            ->where('buyer_id', $seller->id)
            ->where('purpose', 'bidcoins')
            ->where('gateway', 'stripe')
            ->where('status', PaymentStatus::Pending->value)
            ->count();

        return Inertia::render('seller/bidcoins', [
            'bidcoinBalance' => $seller->bidcoin_balance,
            'packs' => $bidcoins->packs(),
            'paymentGateway' => $gateways->publicState(),
            'pendingCheckouts' => $pendingCheckouts,
            'transactions' => collect($transactions->items())->map(fn (BidcoinTransaction $tx) => [
                'id' => $tx->id,
                'delta' => $tx->delta,
                'balance_after' => $tx->balance_after,
                'type' => $tx->type,
                'amount_cents' => $tx->amount_cents,
                'description' => $tx->description,
                'created_at' => $tx->created_at?->toIso8601String(),
            ])->values(),
            'pagination' => [
                'current_page' => $transactions->currentPage(),
                'last_page' => $transactions->lastPage(),
                'total' => $transactions->total(),
                'prev_url' => $transactions->previousPageUrl(),
                'next_url' => $transactions->nextPageUrl(),
            ],
        ]);
    }

    public function purchase(
        Request $request,
        BidcoinService $bidcoins,
        PaymentGatewayManager $gateways,
        StripePaymentGateway $stripe,
    ): HttpResponse|RedirectResponse {
        $data = $request->validate([
            'pack_key' => ['required', 'string', 'max:50'],
        ]);

        /** @var User $seller */
        $seller = $request->user();
        $packKey = (string) $data['pack_key'];

        // Official Stripe Checkout path: NEVER credit Bidcoins until Stripe verifies payment!
        if ($gateways->isStripeActive()) {
            ['payment' => $payment, 'pack' => $pack] = $bidcoins->createPendingStripePackPayment($seller, $packKey);

            try {
                $checkout = $stripe->createPurposeCheckout(
                    payment: $payment,
                    itemName: "{$pack['label']} ({$pack['total_bidcoins']} Bidcoins)",
                    itemDescription: "Mitlance Contest Bidcoins: {$pack['bidcoins']} base + {$pack['bonus_bidcoins']} bonus Bidcoins.",
                    successUrl: route('payments.stripe.return').'?session_id={CHECKOUT_SESSION_ID}',
                    cancelUrl: route('payments.stripe.cancel', ['payment' => $payment->id]),
                    customerEmail: $seller->email,
                    extraMetadata: [
                        'pack_key' => $pack['key'],
                        'total_bidcoins' => (string) $pack['total_bidcoins'],
                    ],
                );
            } catch (Throwable $e) {
                $payment->forceFill([
                    'status' => PaymentStatus::Failed,
                    'payload' => [...(is_array($payment->payload) ? $payment->payload : []), 'init_error' => $e->getMessage()],
                ])->save();

                return back()->with('error', __('Unable to open Stripe Checkout: :msg', ['msg' => $e->getMessage()]));
            }

            $payment->forceFill(['provider_session_id' => $checkout['session_id']])->save();

            return Inertia::location($checkout['redirect_url']);
        }

        // Security guard: never fall through to sandbox if sandbox is disabled
        abort_unless($gateways->isSandboxAllowed(), 403, 'Direct sandbox purchases are disabled.');

        $result = $bidcoins->purchasePack($seller, $packKey);

        return back()->with('success', __(':n Bidcoins added to your wallet! Invoice recorded in Billing.', [
            'n' => $result['total_bidcoins'],
        ]));
    }
}
