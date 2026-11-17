<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Services\EscrowLedgerService;
use Inertia\Inertia;
use Inertia\Response;

class TransactionController extends Controller
{
    public function index(EscrowLedgerService $ledger): Response
    {
        $entries = LedgerEntry::query()
            ->with([
                'wallet:id,user_id,account_code,owner_type,currency',
                'wallet.user:id,name,username',
                'order:id,order_number',
            ])
            ->latest('id')
            ->paginate(30);

        $recentOrders = Order::query()
            ->with(['buyer:id,name,username', 'seller:id,name,username'])
            ->latest('id')
            ->limit(10)
            ->get();

        return Inertia::render('admin/transactions/index', [
            'summary' => $ledger->platformSummary(),
            'entries' => collect($entries->items())->map(fn (LedgerEntry $entry) => [
                'id' => $entry->id,
                'transaction_group' => $entry->transaction_group,
                'wallet_label' => $entry->wallet->owner_type === 'system'
                    ? (string) $entry->wallet->account_code
                    : $entry->wallet->user->name,
                'owner_type' => $entry->wallet->owner_type,
                'direction' => $entry->direction->value,
                'bucket' => $entry->bucket->value,
                'entry_type' => $entry->entry_type->value,
                'entry_label' => $entry->entry_type->label(),
                'amount_cents' => $entry->amount_cents,
                'currency' => $entry->currency,
                'order_id' => $entry->order_id,
                'order_number' => $entry->order?->order_number,
                'description' => $entry->description,
                'available_at' => $entry->available_at?->toIso8601String(),
                'created_at' => $entry->created_at?->toIso8601String(),
            ])->values(),
            'pagination' => [
                'current_page' => $entries->currentPage(),
                'last_page' => $entries->lastPage(),
                'total' => $entries->total(),
                'prev_url' => $entries->previousPageUrl(),
                'next_url' => $entries->nextPageUrl(),
            ],
            'recentOrders' => $recentOrders->map(fn (Order $order) => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'gig_title' => $order->gig_title,
                'buyer_name' => $order->buyer->name,
                'seller_name' => $order->seller->name,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'total_cents' => $order->total_cents,
                'buyer_fee_cents' => $order->buyer_fee_cents,
                'seller_commission_cents' => $order->seller_commission_cents,
                'seller_net_cents' => $order->seller_net_cents,
                'created_at' => $order->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }
}
