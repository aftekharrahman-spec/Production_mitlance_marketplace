<?php

namespace App\Enums;

enum ContestStatus: string
{
    case Open = 'open';
    case Judging = 'judging';
    case Awarded = 'awarded';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open for Bids',
            self::Judging => 'Judging Entries',
            self::Awarded => 'Winner Awarded',
            self::Closed => 'Closed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function acceptsBids(): bool
    {
        return $this === self::Open;
    }

    public function canAwardWinner(): bool
    {
        return in_array($this, [self::Open, self::Judging], true);
    }

    public function isPubliclyBrowseable(): bool
    {
        return in_array($this, [self::Open, self::Judging, self::Awarded], true);
    }
}
