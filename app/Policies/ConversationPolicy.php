<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        return ! $user->isStaff() && $conversation->includesUser($user->id);
    }

    public function inspectReadOnly(User $user, Conversation $conversation): bool
    {
        if (! $user->isStaff()) {
            return false;
        }

        return $user->can(Permission::TicketsManage->value)
            || $user->can(Permission::DisputesMediate->value)
            || $user->can(Permission::DisputesResolve->value)
            || $user->can(Permission::GigsModerate->value);
    }

    public function reply(User $user, Conversation $conversation): bool
    {
        return ! $user->isStaff() && $conversation->includesUser($user->id);
    }

    public function sendOffer(User $user, Conversation $conversation): bool
    {
        return ! $user->isStaff() && $user->isSeller() && $conversation->includesUser($user->id);
    }
}
