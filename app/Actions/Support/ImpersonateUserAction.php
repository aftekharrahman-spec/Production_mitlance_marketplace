<?php

namespace App\Actions\Support;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ImpersonateUserAction
{
    public const SESSION_IMPERSONATOR_ID = 'impersonator_id';

    public const SESSION_IMPERSONATOR_NAME = 'impersonator_name';

    public const SESSION_STARTED_AT = 'impersonation_started_at';

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    public function start(User $actor, User $target, Request $request): void
    {
        abort_unless($actor->can(Permission::UsersImpersonate->value), 403);

        if ($request->session()->has(self::SESSION_IMPERSONATOR_ID)) {
            throw ValidationException::withMessages([
                'impersonation' => 'You are already impersonating an account. Exit first before switching.',
            ]);
        }

        if ($actor->id === $target->id) {
            throw ValidationException::withMessages([
                'impersonation' => 'You cannot impersonate your own account.',
            ]);
        }

        if ($target->isStaff() || $target->hasRole(Role::SuperAdmin->value)) {
            throw ValidationException::withMessages([
                'impersonation' => 'Staff and Super Admin accounts cannot be impersonated.',
            ]);
        }

        if (! $target->status->canSignIn()) {
            throw ValidationException::withMessages([
                'impersonation' => 'Suspended or banned accounts cannot be impersonated.',
            ]);
        }

        $this->audit->log(
            action: 'user.impersonation.started',
            summary: "{$actor->name} started impersonating {$target->name} (@{$target->username})",
            actor: $actor,
            auditable: $target,
            impersonatedUserId: $target->id,
            metadata: [
                'target_email' => $target->email,
                'target_roles' => $target->getRoleNames()->values()->all(),
            ],
            request: $request,
        );

        Auth::guard('web')->login($target);
        $request->session()->regenerate();
        $request->session()->put([
            self::SESSION_IMPERSONATOR_ID => $actor->id,
            self::SESSION_IMPERSONATOR_NAME => $actor->name,
            self::SESSION_STARTED_AT => CarbonImmutable::now()->toIso8601String(),
        ]);
    }

    public function stop(Request $request): ?User
    {
        $impersonatorId = $request->session()->get(self::SESSION_IMPERSONATOR_ID);
        if ($impersonatorId === null) {
            return null;
        }

        /** @var User|null $currentTarget */
        $currentTarget = $request->user();
        $impersonator = User::query()->find((int) $impersonatorId);

        if ($impersonator !== null) {
            $this->audit->log(
                action: 'user.impersonation.stopped',
                summary: "{$impersonator->name} stopped impersonating ".($currentTarget ? $currentTarget->name : 'user'),
                actor: $impersonator,
                auditable: $currentTarget,
                impersonatedUserId: $currentTarget?->id,
                metadata: [
                    'started_at' => $request->session()->get(self::SESSION_STARTED_AT),
                ],
                request: $request,
            );

            Auth::guard('web')->login($impersonator);
            $request->session()->regenerate();
        }

        $request->session()->forget([
            self::SESSION_IMPERSONATOR_ID,
            self::SESSION_IMPERSONATOR_NAME,
            self::SESSION_STARTED_AT,
        ]);

        return $currentTarget;
    }
}
