<?php

namespace App\Enums;

enum SupportChatStatus: string
{
    case Waiting = 'waiting';
    case Active = 'active';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Waiting for Agent',
            self::Active => 'Active Session',
            self::Closed => 'Closed',
        };
    }
}
