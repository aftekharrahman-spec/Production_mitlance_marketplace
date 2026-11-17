<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\TicketStatus;
use App\Models\SupportTicket;
use App\Models\User;

class SupportTicketPolicy
{
    public function view(User $user, SupportTicket $ticket): bool
    {
        return $ticket->user_id === $user->id || $user->can(Permission::TicketsManage->value);
    }

    public function reply(User $user, SupportTicket $ticket): bool
    {
        if ($user->can(Permission::TicketsManage->value)) {
            return true;
        }

        return ! $user->isStaff()
            && $ticket->user_id === $user->id
            && $ticket->status !== TicketStatus::Closed;
    }

    public function manage(User $user, SupportTicket $ticket): bool
    {
        return $user->can(Permission::TicketsManage->value);
    }
}
