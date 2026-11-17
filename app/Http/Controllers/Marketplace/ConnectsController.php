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
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ConnectsController extends Controller
{
    public function index(Request $request, ConnectsService $connects): Response
    {
        /** @var User $seller */
        $seller = $request->user();

        $transactions = $seller->connectsTransactions()->paginate(20);

        return Inertia::render('seller/connects', [
            'connectsBalance' => $seller->connects_balance,
            'bundles' => $connects->bundles(),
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
    ): RedirectResponse {
        $data = $request->validate([
            'bundle_key' => ['required', 'string'],
        ]);

        $bundle = $connects->findBundle((string) $data['bundle_key']);
        if ($bundle === null) {
            return back()->withErrors(['bundle_key' => __('Invalid Connects bundle selected.')]);
        }

        /** @var User $seller */
        $seller = $request->user();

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
