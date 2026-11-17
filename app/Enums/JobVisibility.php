<?php

namespace App\Enums;

enum JobVisibility: string
{
    case Public = 'public';
    case InviteOnly = 'invite_only';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Public',
            self::InviteOnly => 'Invite-Only',
        };
    }
}
