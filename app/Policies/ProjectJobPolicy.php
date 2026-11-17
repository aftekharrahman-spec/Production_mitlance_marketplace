<?php

namespace App\Policies;

use App\Enums\JobVisibility;
use App\Models\ProjectJob;
use App\Models\User;

class ProjectJobPolicy
{
    public function view(?User $user, ProjectJob $job): bool
    {
        if ($job->visibility === JobVisibility::Public) {
            return true;
        }

        if (! $user) {
            return false;
        }

        if ($job->buyer_id === $user->id || $user->isStaff()) {
            return true;
        }

        return $job->invitations()->where('seller_id', $user->id)->exists();
    }

    public function manage(User $user, ProjectJob $job): bool
    {
        return ! $user->isStaff() && $job->buyer_id === $user->id;
    }

    public function submitProposal(User $user, ProjectJob $job): bool
    {
        if ($user->isStaff() || ! $user->isSeller() || $job->buyer_id === $user->id) {
            return false;
        }

        if (! $job->status->acceptsProposals()) {
            return false;
        }

        if ($job->visibility === JobVisibility::InviteOnly) {
            return $job->invitations()->where('seller_id', $user->id)->exists();
        }

        return true;
    }
}
