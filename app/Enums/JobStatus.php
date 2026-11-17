<?php

namespace App\Enums;

enum JobStatus: string
{
    case Open = 'open';
    case InReview = 'in_review';
    case Hired = 'hired';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open for Proposals',
            self::InReview => 'Reviewing Proposals',
            self::Hired => 'Hired',
            self::Closed => 'Closed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function acceptsProposals(): bool
    {
        return in_array($this, [self::Open, self::InReview], true);
    }
}
