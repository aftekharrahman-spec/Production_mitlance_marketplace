<?php

namespace App\Enums;

enum DisputeStatus: string
{
    case Open = 'open';
    case UnderReview = 'under_review';
    case Escalated = 'escalated';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open Dispute',
            self::UnderReview => 'Under Mediation',
            self::Escalated => 'Escalated to Admin',
            self::Resolved => 'Resolved',
            self::Closed => 'Withdrawn / Closed',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Resolved, self::Closed], true);
    }
}
