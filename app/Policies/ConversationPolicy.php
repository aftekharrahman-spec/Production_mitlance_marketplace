<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        return ! $user->isStaff() && $conversation->includesUser($user->id);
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
