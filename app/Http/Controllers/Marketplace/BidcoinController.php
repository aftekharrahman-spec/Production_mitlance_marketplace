<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\BidcoinTransaction;
use App\Models\User;
use App\Services\Contests\BidcoinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BidcoinController extends Controller
{
    public function index(Request $request, BidcoinService $bidcoins): Response
    {
        /** @var User $seller */
        $seller = $request->user();

        $transactions = $seller->bidcoinTransactions()->paginate(20);

        return Inertia::render('seller/bidcoins', [
            'bidcoinBalance' => $seller->bidcoin_balance,
            'packs' => $bidcoins->packs(),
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

    public function purchase(Request $request, BidcoinService $bidcoins): RedirectResponse
    {
        $data = $request->validate([
            'pack_key' => ['required', 'string', 'max:50'],
        ]);

        /** @var User $seller */
        $seller = $request->user();
        $result = $bidcoins->purchasePack($seller, (string) $data['pack_key']);

        return back()->with('success', __(':n Bidcoins added to your wallet! Invoice recorded in Billing.', [
            'n' => $result['total_bidcoins'],
        ]));
    }
}
