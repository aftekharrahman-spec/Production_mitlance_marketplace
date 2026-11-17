<?php

namespace App\Enums;

enum TimesheetStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Awaiting Buyer Review',
            self::Approved => 'Approved',
            self::Paid => 'Settled & Released',
        };
    }
}
