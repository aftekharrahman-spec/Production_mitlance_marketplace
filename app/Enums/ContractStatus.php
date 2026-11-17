<?php

namespace App\Enums;

enum ContractStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Completed = 'completed';
    case Ended = 'ended';
    case Disputed = 'disputed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Paused => 'Paused',
            self::Completed => 'Completed',
            self::Ended => 'Ended',
            self::Disputed => 'Disputed',
        };
    }
}
