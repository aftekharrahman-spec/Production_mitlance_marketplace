<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\SellerLevel;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\AuditLogger;
use App\Services\EscrowLedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserManagementController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::UsersView->value), 403);

        $search = trim($request->string('q')->toString());
        $roleFilter = $request->string('role', 'all')->toString();
        $statusFilter = $request->string('status', 'all')->toString();
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';

        $users = User::query()
            ->with(['roles:id,name', 'sellerProfile:id,user_id,level,is_pro_verified,rating_avg,completed_orders_count'])
            ->withCount(['buyerOrders', 'sellerOrders', 'gigs'])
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

        return Inertia::render('admin/users/index', [
            'filters' => [
                'q' => $search,
                'role' => $roleFilter,
                'status' => $statusFilter,
            ],
            'summary' => [
                'total_members' => User::marketplaceMembers()->count(),
                'active_members' => User::marketplaceMembers()->where('status', UserStatus::Active->value)->count(),
                'suspended_count' => User::query()->whereIn('status', [UserStatus::Suspended->value, UserStatus::Banned->value])->count(),
                'pro_sellers' => SellerProfile::query()->where('is_pro_verified', true)->count(),
            ],
            'users' => collect($users->items())->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'email' => $u->email,
                'status' => $u->status->value,
                'is_staff' => $u->is_staff,
                'country_code' => $u->country_code,
                'roles' => $u->getRoleNames()->values()->all(),
                'seller_level' => $u->sellerProfile?->level->value,
                'seller_level_label' => $u->sellerProfile?->level->label(),
                'is_pro_verified' => $u->sellerProfile !== null && $u->sellerProfile->is_pro_verified,
                'orders_count' => (int) ($u->buyer_orders_count ?? 0) + (int) ($u->seller_orders_count ?? 0),
                'gigs_count' => (int) ($u->gigs_count ?? 0),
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
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::UsersView->value), 403);

        $user->load(['roles:id,name', 'sellerProfile', 'kycVerifications', 'phoneVerifications', 'taxProfile']);

        $recentOrders = Order::query()
            ->where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
            ->latest('id')
            ->limit(10)
            ->get(['id', 'order_number', 'gig_title', 'status', 'total_cents', 'created_at'])
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'title' => $o->gig_title,
                'status_label' => $o->status->label(),
                'total_cents' => $o->total_cents,
                'created_at' => $o->created_at?->toIso8601String(),
            ])
            ->values();

        $recentContracts = Contract::query()
            ->where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
            ->latest('id')
            ->limit(10)
            ->get(['id', 'contract_number', 'title', 'status', 'agreed_amount_cents', 'created_at'])
            ->map(fn (Contract $c) => [
                'id' => $c->id,
                'contract_number' => $c->contract_number,
                'title' => $c->title,
                'status_label' => $c->status->label(),
                'agreed_amount_cents' => $c->agreed_amount_cents,
                'created_at' => $c->created_at?->toIso8601String(),
            ])
            ->values();

        $auditLogs = AuditLog::query()
            ->where(fn ($q) => $q->where('impersonated_user_id', $user->id)
                ->orWhere(fn ($sq) => $sq->where('auditable_type', User::class)->where('auditable_id', $user->id)))
            ->with('actor:id,name')
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (AuditLog $l) => [
                'id' => $l->id,
                'action' => $l->action,
                'summary' => $l->summary,
                'actor_name' => $l->actor !== null ? $l->actor->name : 'System',
                'created_at' => $l->created_at->toIso8601String(),
            ])
            ->values();

        return Inertia::render('admin/users/show', [
            'member' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'status' => $user->status->value,
                'is_staff' => $user->is_staff,
                'roles' => $user->getRoleNames()->values()->all(),
                'country_code' => $user->country_code,
                'connects_balance' => $user->connects_balance,
                'email_verified' => $user->hasVerifiedEmail(),
                'phone_verified' => $user->hasVerifiedPhone(),
                'kyc_status' => $user->latestKycVerification()?->status->value ?? 'none',
                'tax_completed' => $user->hasTaxProfile(),
                'created_at' => $user->created_at?->toIso8601String(),
                'seller_profile' => $user->sellerProfile ? [
                    'display_name' => $user->sellerProfile->display_name,
                    'level' => $user->sellerProfile->level->value,
                    'level_label' => $user->sellerProfile->level->label(),
                    'is_pro_verified' => $user->sellerProfile->is_pro_verified,
                    'rating_avg' => $user->sellerProfile->rating_avg,
                    'reviews_count' => $user->sellerProfile->reviews_count,
                    'completed_orders_count' => $user->sellerProfile->completed_orders_count,
                    'on_time_rate' => $user->sellerProfile->on_time_rate,
                    'completion_rate' => $user->sellerProfile->completion_rate,
                ] : null,
            ],
            'wallet' => $ledger->sellerBalances($user->id),
            'orders' => $recentOrders,
            'contracts' => $recentContracts,
            'auditLogs' => $auditLogs,
            'canManageUsers' => $actor->can(Permission::UsersManage->value),
            'sellerLevels' => collect(SellerLevel::cases())->map(fn (SellerLevel $l) => ['value' => $l->value, 'label' => $l->label()])->values(),
        ]);
    }

    public function updateStatus(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::UsersManage->value), 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_map(fn (UserStatus $s) => $s->value, UserStatus::cases()))],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($actor->id === $user->id) {
            return back()->with('error', __('You cannot change your own account status.'));
        }

        if ($user->hasRole(Role::SuperAdmin->value) && ! $actor->hasRole(Role::SuperAdmin->value)) {
            abort(403, 'Only a Super Admin can modify another Super Admin.');
        }

        $nextStatus = UserStatus::from((string) $data['status']);

        if ($user->hasRole(Role::SuperAdmin->value) && ! $nextStatus->canSignIn()) {
            $activeSupers = User::role(Role::SuperAdmin->value)->where('status', UserStatus::Active->value)->count();
            if ($activeSupers <= 1) {
                return back()->with('error', __('Cannot suspend or ban the last active Super Admin.'));
            }
        }

        $previous = $user->status->value;
        $user->forceFill(['status' => $nextStatus])->save();

        $audit->log(
            action: 'user.status.updated',
            summary: "Changed account status for {$user->name} ({$previous} -> {$nextStatus->value})",
            actor: $actor,
            auditable: $user,
            metadata: ['previous_status' => $previous, 'new_status' => $nextStatus->value, 'reason' => $data['reason'] ?? null],
        );

        return back()->with('success', __("Account status updated to {$nextStatus->value}."));
    }

    public function updateSellerLevel(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::UsersManage->value), 403);

        if ($user->isStaff()) {
            return back()->with('error', __('Staff accounts do not have seller profiles.'));
        }

        $data = $request->validate([
            'level' => ['required', Rule::in(array_map(fn (SellerLevel $l) => $l->value, SellerLevel::cases()))],
            'is_pro_verified' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:400'],
        ]);

        $profile = $user->sellerProfile;
        if ($profile === null) {
            return back()->with('error', __('This member has not created a Seller Profile yet.'));
        }

        $nextLevel = SellerLevel::from((string) $data['level']);
        $previousLevel = $profile->level->value;
        $isPro = (bool) $data['is_pro_verified'];

        $profile->forceFill([
            'level' => $nextLevel,
            'is_pro_verified' => $isPro,
        ])->save();

        $audit->log(
            action: 'user.seller_level.updated',
            summary: "Adjusted seller level for {$user->name} ({$previousLevel} -> {$nextLevel->value})",
            actor: $actor,
            auditable: $user,
            metadata: ['previous_level' => $previousLevel, 'new_level' => $nextLevel->value, 'is_pro_verified' => $isPro, 'reason' => $data['reason'] ?? null],
        );

        $user->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Seller Level Updated: {$nextLevel->label()}",
            body: $isPro
                ? "Your seller badge was updated to {$nextLevel->label()} (Pro Verified)."
                : "Your seller level was updated to {$nextLevel->label()}.",
            actionUrl: route('sellers.show', $user->username ?? '', absolute: false),
            actionLabel: 'View Profile',
        ));

        return back()->with('success', __("Updated {$user->name} to {$nextLevel->label()}."));
    }
}
