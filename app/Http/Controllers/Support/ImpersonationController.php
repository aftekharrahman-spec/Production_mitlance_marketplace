<?php

namespace App\Http\Controllers\Support;

use App\Actions\Support\ImpersonateUserAction;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    public function start(Request $request, User $user, ImpersonateUserAction $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::UsersImpersonate->value), 403);

        $action->start($actor, $user, $request);

        return redirect()->route($user->homeRoute())->with('success', __("Now impersonating {$user->name}. All actions are audited."));
    }

    public function stop(Request $request, ImpersonateUserAction $action): RedirectResponse
    {
        $target = $action->stop($request);

        if ($target !== null) {
            return redirect()->route('support.users.show', $target->id)->with('success', __("Exited impersonation session for {$target->name}."));
        }

        /** @var User $user */
        $user = $request->user();

        return redirect()->route($user->homeRoute());
    }
}
