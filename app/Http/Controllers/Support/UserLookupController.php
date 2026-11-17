<?php

namespace App\Http\Controllers\Support;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Conversation;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\EscrowLedgerService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserLookupController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $staff */
        $staff = $request->user();
        abort_unless($staff->can(Permission::UsersView->value), 403);

        $search = trim($request->string('q')->toString());
        $roleFilter = $request->string('role', 'all')->toString();
        $statusFilter = $request->string('status', 'all')->toString();
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';

        $users = User::query()
            ->with(['roles:id,name', 'sellerProfile:id,user_id,level,rating_avg,completed_orders_count'])
            ->withCount(['buyerOrders', 'sellerOrders', 'supportTickets'])
            ->when($search !== '', function ($q) use ($like, $search): void {
                $q->where(function ($sq) use ($like, $search): void {
                    $sq->where('name', 'like', $like)
                        ->orWhere('username', 'like', $like)
                        ->orWhere('email', 'like', $like);
                    if (ctype_digit($search)) {
                        $sq->orWhere('id', (int) $search);
                    }
                });
            })
            ->when($roleFilter !== 'all' && $roleFilter !== '', fn ($q) => $q->role($roleFilter))
            ->when($statusFilter !== 'all' && $statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('support/users', [
            'filters' => [
                'q' => $search,
                'role' => $roleFilter,
                'status' => $statusFilter,
            ],
            'users' => collect($users->items())->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'email' => $u->email,
                'status' => $u->status->value,
                'is_staff' => $u->is_staff,
                'roles' => $u->getRoleNames()->values()->all(),
                'seller_level' => $u->sellerProfile?->level?->label(),
                'orders_count' => (int) ($u->buyer_orders_count ?? 0) + (int) ($u->seller_orders_count ?? 0),
                'tickets_count' => (int) ($u->support_tickets_count ?? 0),
                'last_seen_at' => $u->last_seen_at?->toIso8601String(),
                'created_at' => $u->created_at?->toIso8601String(),
            ])->values(),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
                'prev_url' => $users->previousPageUrl(),
                'next_url' => $users->nextPageUrl(),
            ],
            'roleOptions' => collect(Role::cases())->map(fn (Role $r) => ['value' => $r->value, 'label' => $r->label()])->values(),
        ]);
    }

    public function show(Request $request, User $user, EscrowLedgerService $ledger): Response
    {
        /** @var User $staff */
        $staff = $request->user();
        abort_unless($staff->can(Permission::UsersView->value), 403);

        $user->load(['roles:id,name', 'sellerProfile', 'kycVerifications', 'phoneVerifications', 'taxProfile']);

        $orders = Order::query()
            ->where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
            ->with(['buyer:id,name,username', 'seller:id,name,username'])
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'gig_title' => $o->gig_title,
                'status' => $o->status->value,
                'status_label' => $o->status->label(),
                'total_cents' => $o->total_cents,
                'role_in_order' => $o->buyer_id === $user->id ? 'Buyer' : 'Seller',
                'counterparty_name' => $o->buyer_id === $user->id ? $o->seller->name : $o->buyer->name,
                'created_at' => $o->created_at?->toIso8601String(),
            ])
            ->values();

        $contracts = Contract::query()
            ->where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
            ->with(['buyer:id,name', 'seller:id,name'])
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (Contract $c) => [
                'id' => $c->id,
                'contract_number' => $c->contract_number,
                'title' => $c->title,
                'contract_type_label' => $c->contract_type->label(),
                'status_label' => $c->status->label(),
                'agreed_amount_cents' => $c->agreed_amount_cents,
                'role_in_contract' => $c->buyer_id === $user->id ? 'Client' : 'Freelancer',
                'counterparty_name' => $c->buyer_id === $user->id ? $c->seller->name : $c->buyer->name,
                'created_at' => $c->created_at?->toIso8601String(),
            ])
            ->values();

        $conversations = Conversation::query()
            ->where(fn ($q) => $q->where('participant_one_id', $user->id)->orWhere('participant_two_id', $user->id))
            ->with(['participantOne:id,name,username', 'participantTwo:id,name,username', 'latestMessage'])
            ->orderByDesc('last_message_at')
            ->limit(10)
            ->get()
            ->map(fn (Conversation $c) => [
                'id' => $c->id,
                'participant_one' => $c->participantOne->name,
                'participant_two' => $c->participantTwo->name,
                'last_message_preview' => $c->latestMessage !== null ? (string) ($c->latestMessage->body ?? '') : '',
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ])
            ->values();

        $tickets = SupportTicket::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (SupportTicket $t) => [
                'id' => $t->id,
                'ticket_number' => $t->ticket_number,
                'subject' => $t->subject,
                'status_label' => $t->status->label(),
                'priority_label' => $t->priority->label(),
                'created_at' => $t->created_at?->toIso8601String(),
            ])
            ->values();

        $disputes = Dispute::query()
            ->where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (Dispute $d) => [
                'id' => $d->id,
                'dispute_number' => $d->dispute_number,
                'status_label' => $d->status->label(),
                'escrow_amount_cents' => $d->escrow_amount_cents,
                'created_at' => $d->created_at?->toIso8601String(),
            ])
            ->values();

        $auditLogs = AuditLog::query()
            ->where(fn ($q) => $q->where('impersonated_user_id', $user->id)
                ->orWhere(fn ($sq) => $sq->where('auditable_type', User::class)->where('auditable_id', $user->id)))
            ->with('actor:id,name')
            ->latest('id')
            ->limit(12)
            ->get()
            ->map(fn (AuditLog $l) => [
                'id' => $l->id,
                'action' => $l->action,
                'summary' => $l->summary,
                'actor_name' => $l->actor?->name,
                'ip_address' => $l->ip_address,
                'created_at' => $l->created_at->toIso8601String(),
            ])
            ->values();

        return Inertia::render('support/user-show', [
            'member' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'status' => $user->status->value,
                'is_staff' => $user->is_staff,
                'roles' => $user->getRoleNames()->values()->all(),
                'active_mode' => $user->active_mode->value,
                'country_code' => $user->country_code,
                'connects_balance' => $user->connects_balance,
                'email_verified' => $user->hasVerifiedEmail(),
                'phone_verified' => $user->hasVerifiedPhone(),
                'kyc_status' => $user->latestKycVerification()?->status->value ?? 'none',
                'tax_completed' => $user->hasTaxProfile(),
                'last_seen_at' => $user->last_seen_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
                'seller_profile' => $user->sellerProfile ? [
                    'display_name' => $user->sellerProfile->display_name,
                    'level' => $user->sellerProfile->level->label(),
                    'avg_rating' => $user->sellerProfile->rating_avg,
                    'reviews_count' => $user->sellerProfile->reviews_count,
                    'orders_completed' => $user->sellerProfile->completed_orders_count,
                    'on_time_rate' => $user->sellerProfile->on_time_rate,
                ] : null,
            ],
            'wallet' => $ledger->sellerBalances($user->id),
            'orders' => $orders,
            'contracts' => $contracts,
            'conversations' => $conversations,
            'tickets' => $tickets,
            'disputes' => $disputes,
            'auditLogs' => $auditLogs,
            'canImpersonate' => $staff->can(Permission::UsersImpersonate->value)
                && ! $user->isStaff()
                && $user->status->canSignIn()
                && $staff->id !== $user->id,
            'canInspectContent' => $staff->can(Permission::TicketsManage->value)
                || $staff->can(Permission::DisputesMediate->value)
                || $staff->can(Permission::DisputesResolve->value),
        ]);
    }
}
