<?php

namespace App\Policies;

use App\Models\Proposal;
use App\Models\User;

class ProposalPolicy
{
    public function view(User $user, Proposal $proposal): bool
    {
        if ($proposal->seller_id === $user->id) {
            return true;
        }

        return $proposal->job->buyer_id === $user->id || $user->isStaff();
    }

    public function withdraw(User $user, Proposal $proposal): bool
    {
        return ! $user->isStaff() && $proposal->seller_id === $user->id;
    }

    public function manageByBuyer(User $user, Proposal $proposal): bool
    {
        return ! $user->isStaff() && $proposal->job->buyer_id === $user->id;
    }
}
