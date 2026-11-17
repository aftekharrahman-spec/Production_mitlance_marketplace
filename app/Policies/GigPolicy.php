<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Gig;
use App\Models\User;

class GigPolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->isStaff() && $user->isSeller();
    }

    public function view(?User $user, Gig $gig): bool
    {
        if ($gig->status->isPubliclyVisible()) {
            return true;
        }

        if (! $user) {
            return false;
        }

        return $gig->user_id === $user->id || $user->can(Permission::GigsModerate->value);
    }

    public function create(User $user): bool
    {
        return ! $user->isStaff() && $user->isSeller();
    }

    public function update(User $user, Gig $gig): bool
    {
        return $gig->user_id === $user->id;
    }

    public function delete(User $user, Gig $gig): bool
    {
        return $gig->user_id === $user->id;
    }

    public function publish(User $user, Gig $gig): bool
    {
        return $gig->user_id === $user->id;
    }

    public function moderate(User $user): bool
    {
        return $user->can(Permission::GigsModerate->value);
    }
}
