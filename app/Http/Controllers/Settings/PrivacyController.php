<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Review;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class PrivacyController extends Controller
{
    public function show(Request $request): InertiaResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentSessionId = $request->hasSession() ? $request->session()->getId() : '';

        $sessions = [];
        if (config('session.driver') === 'database' && Schema::hasTable((string) config('session.table', 'sessions'))) {
            $rows = DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->orderByDesc('last_activity')
                ->limit(15)
                ->get(['id', 'ip_address', 'user_agent', 'last_activity']);

            foreach ($rows as $row) {
                $sessions[] = [
                    'id' => (string) $row->id,
                    'ip_address' => $row->ip_address ? (string) $row->ip_address : null,
                    'user_agent' => $row->user_agent ? (string) $row->user_agent : null,
                    'is_current' => (string) $row->id === $currentSessionId,
                    'last_active' => date('c', (int) $row->last_activity),
                ];
            }
        }

        return Inertia::render('settings/privacy', [
            'sessions' => $sessions,
            'sessionDriver' => (string) config('session.driver'),
        ]);
    }

    public function export(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Wallet|null $wallet */
        $wallet = $user->wallet;
        $ledgerEntries = $wallet !== null
            ? LedgerEntry::query()
                ->where('wallet_id', $wallet->id)
                ->latest('id')
                ->limit(500)
                ->get(['id', 'transaction_group', 'direction', 'bucket', 'entry_type', 'amount_cents', 'currency', 'description', 'created_at'])
                ->map(fn (LedgerEntry $e) => [
                    'id' => $e->id,
                    'transaction_group' => $e->transaction_group,
                    'direction' => $e->direction->value,
                    'bucket' => $e->bucket->value,
                    'entry_type' => $e->entry_type->value,
                    'amount_cents' => $e->amount_cents,
                    'currency' => $e->currency,
                    'description' => $e->description,
                    'created_at' => $e->created_at?->toIso8601String(),
                ])
                ->values()
                ->all()
            : [];

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'platform' => config('app.name'),
            'account' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'country_code' => $user->country_code,
                'timezone' => $user->timezone,
                'locale' => $user->locale,
                'currency' => $user->currency,
                'active_mode' => $user->active_mode->value,
                'email_verified_at' => $user->email_verified_at !== null ? (string) $user->email_verified_at : null,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'notification_preferences' => $user->notificationPreferences(),
            'orders_as_buyer' => Order::query()
                ->where('buyer_id', $user->id)
                ->get(['id', 'order_number', 'gig_title', 'total_cents', 'currency', 'status', 'created_at'])
                ->map(fn (Order $o) => [
                    'order_number' => $o->order_number,
                    'gig_title' => $o->gig_title,
                    'total_cents' => $o->total_cents,
                    'currency' => $o->currency,
                    'status' => $o->status->value,
                    'created_at' => $o->created_at?->toIso8601String(),
                ])->values()->all(),
            'orders_as_seller' => Order::query()
                ->where('seller_id', $user->id)
                ->get(['id', 'order_number', 'gig_title', 'seller_net_cents', 'currency', 'status', 'created_at'])
                ->map(fn (Order $o) => [
                    'order_number' => $o->order_number,
                    'gig_title' => $o->gig_title,
                    'seller_net_cents' => $o->seller_net_cents,
                    'currency' => $o->currency,
                    'status' => $o->status->value,
                    'created_at' => $o->created_at?->toIso8601String(),
                ])->values()->all(),
            'contracts' => Contract::query()
                ->where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
                ->get(['id', 'contract_number', 'title', 'contract_type', 'agreed_amount_cents', 'status', 'created_at'])
                ->map(fn (Contract $c) => [
                    'contract_number' => $c->contract_number,
                    'title' => $c->title,
                    'contract_type' => $c->contract_type->value,
                    'agreed_amount_cents' => $c->agreed_amount_cents,
                    'status' => $c->status->value,
                    'created_at' => $c->created_at?->toIso8601String(),
                ])->values()->all(),
            'invoices' => Invoice::query()
                ->where('user_id', $user->id)
                ->get(['id', 'invoice_number', 'total_cents', 'currency', 'status', 'issued_at'])
                ->map(fn (Invoice $inv) => [
                    'invoice_number' => $inv->invoice_number,
                    'total_cents' => $inv->total_cents,
                    'currency' => $inv->currency,
                    'status' => $inv->status->value,
                    'issued_at' => $inv->issued_at->toIso8601String(),
                ])->values()->all(),
            'reviews_authored' => Review::query()
                ->where('reviewer_id', $user->id)
                ->get(['id', 'overall_rating', 'comment', 'created_at'])
                ->map(fn (Review $r) => [
                    'overall_rating' => $r->overall_rating,
                    'comment' => $r->comment,
                    'created_at' => $r->created_at?->toIso8601String(),
                ])->values()->all(),
            'support_tickets' => SupportTicket::query()
                ->where('user_id', $user->id)
                ->with(['replies' => fn ($q) => $q->where('is_internal_note', false)])
                ->get()
                ->map(fn (SupportTicket $t) => [
                    'ticket_number' => $t->ticket_number,
                    'subject' => $t->subject,
                    'category' => $t->category->value,
                    'priority' => $t->priority->value,
                    'status' => $t->status->value,
                    'created_at' => $t->created_at?->toIso8601String(),
                    'replies' => $t->replies->map(fn (SupportTicketReply $r) => [
                        'author_role' => $r->author_role,
                        'body' => $r->body,
                        'created_at' => $r->created_at?->toIso8601String(),
                    ])->values()->all(),
                ])->values()->all(),
            'wallet_ledger' => $ledgerEntries,
        ];

        $json = (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="hirely-personal-data-'.$user->id.'.json"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function logoutOtherSessions(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        /** @var User $user */
        $user = $request->user();

        if (config('session.driver') === 'database' && Schema::hasTable((string) config('session.table', 'sessions'))) {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        return back()->with('success', __('Signed out all other active browser sessions.'));
    }
}
