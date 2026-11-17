<?php

namespace App\Enums;

enum MilestoneStatus: string
{
    case Draft = 'draft';
    case Funded = 'funded';
    case Submitted = 'submitted';
    case RevisionRequested = 'revision_requested';
    case Approved = 'approved';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Awaiting Escrow Funding',
            self::Funded => 'Funded in Escrow',
            self::Submitted => 'Work Submitted',
            self::RevisionRequested => 'Revision Requested',
            self::Approved => 'Approved & Released',
            self::Refunded => 'Refunded',
        };
    }
}
