<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountMode;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class StaffManagementController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::StaffManage->value), 403);

        $staff = User::query()
            ->where('is_staff', true)
            ->with(['roles:id,name', 'permissions:id,name'])
            ->latest('id')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'email' => $u->email,
                'status' => $u->status->value,
                'roles' => $u->getRoleNames()->values()->all(),
                'permissions' => $u->getAllPermissions()->pluck('name')->values()->all(),
                'last_seen_at' => $u->last_seen_at?->toIso8601String(),
                'created_at' => $u->created_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('admin/staff/index', [
            'staffMembers' => $staff,
            'staffRoles' => collect(Role::staff())->map(fn (Role $r) => [
                'value' => $r->value,
                'label' => $r->label(),
                'permissions' => array_map(fn (Permission $p) => $p->value, $r->permissions()),
            ])->values(),
            'allPermissions' => array_map(fn (Permission $p) => $p->value, Permission::cases()),
            'isSuperAdminActor' => $actor->hasRole(Role::SuperAdmin->value),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::StaffManage->value), 403);

        $staffRoleValues = array_map(fn (Role $r) => $r->value, Role::staff());

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9_]+$/', 'unique:users,username'],
            'email' => ['required', 'email', 'max:120', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8)],
            'role' => ['required', Rule::in($staffRoleValues)],
        ]);

        $targetRole = Role::from((string) $data['role']);
        if ($targetRole === Role::SuperAdmin && ! $actor->hasRole(Role::SuperAdmin->value)) {
            abort(403, 'Only a Super Admin can create another Super Admin account.');
        }

        $member = User::query()->create([
            'name' => trim((string) $data['name']),
            'username' => strtolower(trim((string) $data['username'])),
            'email' => strtolower(trim((string) $data['email'])),
            'password' => Hash::make((string) $data['password']),
        ]);

        $member->forceFill([
            'email_verified_at' => CarbonImmutable::now(),
            'is_staff' => true,
            'active_mode' => AccountMode::Buyer,
            'status' => UserStatus::Active,
        ])->save();

        $member->syncRoles([$targetRole->value]);

        $audit->log(
            action: 'staff.created',
            summary: "Created {$targetRole->label()} staff account for {$member->name}",
            actor: $actor,
            auditable: $member,
            metadata: ['role' => $targetRole->value, 'email' => $member->email],
        );

        return back()->with('success', __("Staff account created for {$member->name} ({$targetRole->label()})."));
    }

    public function update(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::StaffManage->value), 403);
        abort_unless($user->isStaff(), 404);

        $staffRoleValues = array_map(fn (Role $r) => $r->value, Role::staff());

        $data = $request->validate([
            'role' => ['required', Rule::in($staffRoleValues)],
            'status' => ['required', Rule::in(array_map(fn (UserStatus $s) => $s->value, UserStatus::cases()))],
        ]);

        $nextRole = Role::from((string) $data['role']);
        $nextStatus = UserStatus::from((string) $data['status']);

        if (($user->hasRole(Role::SuperAdmin->value) || $nextRole === Role::SuperAdmin) && ! $actor->hasRole(Role::SuperAdmin->value)) {
            abort(403, 'Only Super Admin can assign or modify Super Admin privileges.');
        }

        if ($user->id === $actor->id && ! $nextStatus->canSignIn()) {
            return back()->with('error', __('You cannot deactivate your own active staff account.'));
        }

        if ($user->hasRole(Role::SuperAdmin->value) && ($nextRole !== Role::SuperAdmin || ! $nextStatus->canSignIn())) {
            $activeSupers = User::role(Role::SuperAdmin->value)->where('status', UserStatus::Active->value)->count();
            if ($activeSupers <= 1) {
                return back()->with('error', __('Cannot demote or disable the last active Super Admin.'));
            }
        }

        $previousRoles = $user->getRoleNames()->values()->all();
        $user->forceFill(['status' => $nextStatus])->save();
        $user->syncRoles([$nextRole->value]);

        $audit->log(
            action: 'staff.updated',
            summary: "Updated staff {$user->name} to {$nextRole->label()} ({$nextStatus->value})",
            actor: $actor,
            auditable: $user,
            metadata: ['previous_roles' => $previousRoles, 'new_role' => $nextRole->value, 'status' => $nextStatus->value],
        );

        return back()->with('success', __("Updated {$user->name} role & access."));
    }
}
