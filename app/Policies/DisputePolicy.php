<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Dispute;
use App\Models\User;

class DisputePolicy
{
    public function view(User $user, Dispute $dispute): bool
    {
        if ($dispute->buyer_id === $user->id || $dispute->seller_id === $user->id) {
            return true;
        }

        return $user->can(Permission::DisputesMediate->value) || $user->can(Permission::DisputesResolve->value);
    }

    public function postEvidence(User $user, Dispute $dispute): bool
    {
        if ($dispute->status->isTerminal()) {
            return false;
        }

        return $this->view($user, $dispute);
    }

    public function mediate(User $user, Dispute $dispute): bool
    {
        if ($dispute->status->isTerminal()) {
            return false;
        }

        return $user->can(Permission::DisputesMediate->value) || $user->can(Permission::DisputesResolve->value);
    }

    public function resolve(User $user, Dispute $dispute): bool
    {
        if ($dispute->status->isTerminal()) {
            return false;
        }

        return $user->can(Permission::DisputesResolve->value);
    }

    public function withdraw(User $user, Dispute $dispute): bool
    {
        return ! $user->isStaff()
            && $dispute->opened_by === $user->id
            && ! $dispute->status->isTerminal();
    }
}
