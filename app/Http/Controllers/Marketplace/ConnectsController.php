<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Billing\IssueInvoiceForPaymentAction;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\ConnectsTransaction;
use App\Models\Payment;
use App\Models\User;
use App\Services\EscrowLedgerService;
use App\Services\Jobs\ConnectsService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\StripePaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

class ConnectsController extends Controller
{
    public function index(
        Request $request,
        ConnectsService $connects,
        PaymentGatewayManager $gateways,
    ): Response {
        /** @var User $seller */
        $seller = $request->user();

        $transactions = $seller->connectsTransactions()->paginate(20);

        return Inertia::render('seller/connects', [
            'connectsBalance' => $seller->connects_balance,
            'bundles' => $connects->bundles(),
            'paymentGateway' => $gateways->publicState(),
            'transactions' => collect($transactions->items())->map(fn (ConnectsTransaction $tx) => [
                'id' => $tx->id,
                'delta' => $tx->delta,
                'balance_after' => $tx->balance_after,
                'type' => $tx->type,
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
        ConnectsService $connects,
        EscrowLedgerService $ledger,
        IssueInvoiceForPaymentAction $invoices,
        PaymentGatewayManager $gateways,
        StripePaymentGateway $stripe,
    ): HttpResponse|RedirectResponse {
        $data = $request->validate([
            'bundle_key' => ['required', 'string'],
        ]);

        $bundle = $connects->findBundle((string) $data['bundle_key']);
        if ($bundle === null) {
            return back()->withErrors(['bundle_key' => __('Invalid Connects bundle selected.')]);
        }

        /** @var User $seller */
        $seller = $request->user();

        // Official Stripe Checkout path: NEVER credit Connects until Stripe verifies payment!
        if ($gateways->isStripeActive()) {
            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'order_id' => null,
                'purpose' => 'connects',
                'buyer_id' => $seller->id,
                'gateway' => 'stripe',
                'idempotency_key' => 'con_'.$seller->id.'_'.Str::uuid()->toString(),
                'amount_cents' => $bundle['price_cents'],
                'currency' => 'USD',
                'status' => PaymentStatus::Pending,
                'payload' => [
                    'bundle_key' => $bundle['key'],
                    'bundle' => $bundle,
                ],
            ]);

            try {
                $checkout = $stripe->createPurposeCheckout(
                    payment: $payment,
                    itemName: "{$bundle['label']} ({$bundle['connects']} Connects)",
                    itemDescription: "Mitlance Job Proposal Connects: {$bundle['connects']} Connects credit bundle.",
                    successUrl: route('payments.stripe.return').'?session_id={CHECKOUT_SESSION_ID}',
                    cancelUrl: route('payments.stripe.cancel', ['payment' => $payment->id]),
                    customerEmail: $seller->email,
                    extraMetadata: [
                        'bundle_key' => $bundle['key'],
                        'connects' => (string) $bundle['connects'],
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

        abort_unless($gateways->isSandboxAllowed(), 403, 'Direct sandbox purchases are disabled.');

        DB::transaction(function () use ($seller, $bundle, $connects, $ledger, $invoices) {
            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'order_id' => null,
                'purpose' => 'connects',
                'buyer_id' => $seller->id,
                'gateway' => 'sandbox',
                'provider_payment_id' => 'pi_con_'.Str::random(24),
                'idempotency_key' => 'con_'.$seller->id.'_'.Str::uuid()->toString(),
                'amount_cents' => $bundle['price_cents'],
                'currency' => 'USD',
                'status' => PaymentStatus::Succeeded,
                'paid_at' => CarbonImmutable::now(),
            ]);

            $ledger->recordConnectsPurchase($seller, $payment, $bundle['label']);

            $connects->credit(
                user: $seller,
                amount: $bundle['connects'],
                type: 'bundle_purchase',
                description: "Purchased {$bundle['label']}",
                refType: Payment::class,
                refId: $payment->id,
            );

            $invoices->execute(
                payment: $payment,
                counterpartyId: null,
                subtotalCents: $bundle['price_cents'],
                feeCents: 0,
                customLines: [
                    [
                        'description' => "Connects Bundle: {$bundle['label']} ({$bundle['connects']} Connects)",
                        'qty' => 1,
                        'unit_cents' => $bundle['price_cents'],
                        'total_cents' => $bundle['price_cents'],
                    ],
                ],
            );
        });

        return back()->with('success', __(':n Connects added to your balance!', ['n' => $bundle['connects']]));
    }
}
