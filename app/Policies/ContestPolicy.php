<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Contest;
use App\Models\User;

class ContestPolicy
{
    public function view(?User $user, Contest $contest): bool
    {
        if ($contest->status->isPubliclyBrowseable()) {
            return true;
        }

        if (! $user) {
            return false;
        }

        return $contest->buyer_id === $user->id || $user->can(Permission::ContestsView->value);
    }

    public function manage(User $user, Contest $contest): bool
    {
        return ! $user->isStaff() && $contest->buyer_id === $user->id;
    }

    public function bid(User $user, Contest $contest): bool
    {
        if ($user->isStaff() || ! $user->isSeller() || $contest->buyer_id === $user->id) {
            return false;
        }

        return $contest->isAcceptingBidsNow();
    }
}
