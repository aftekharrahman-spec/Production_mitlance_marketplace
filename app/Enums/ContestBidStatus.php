<?php

namespace App\Enums;

enum ContestBidStatus: string
{
    case Submitted = 'submitted';
    case Shortlisted = 'shortlisted';
    case Winner = 'winner';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';
    case Disqualified = 'disqualified';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::Shortlisted => 'Shortlisted',
            self::Winner => 'Winner',
            self::Declined => 'Not Selected',
            self::Withdrawn => 'Withdrawn',
            self::Disqualified => 'Disqualified',
        };
    }

    public function isActiveEntry(): bool
    {
        return in_array($this, [self::Submitted, self::Shortlisted, self::Winner], true);
    }

    public function canBeAwarded(): bool
    {
        return in_array($this, [self::Submitted, self::Shortlisted], true);
    }
}
