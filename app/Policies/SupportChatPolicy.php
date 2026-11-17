<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\SupportChatStatus;
use App\Models\SupportChat;
use App\Models\User;

class SupportChatPolicy
{
    public function view(User $user, SupportChat $chat): bool
    {
        return (! $user->isStaff() && $chat->user_id === $user->id)
            || $user->can(Permission::TicketsManage->value);
    }

    public function sendMessage(User $user, SupportChat $chat): bool
    {
        if ($chat->status === SupportChatStatus::Closed) {
            return false;
        }

        if ($user->can(Permission::TicketsManage->value)) {
            return true;
        }

        return ! $user->isStaff() && $chat->user_id === $user->id;
    }

    public function close(User $user, SupportChat $chat): bool
    {
        return $this->view($user, $chat) && $chat->status !== SupportChatStatus::Closed;
    }

    public function manage(User $user, SupportChat $chat): bool
    {
        return $user->can(Permission::TicketsManage->value);
    }
}
