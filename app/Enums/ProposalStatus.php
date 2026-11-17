<?php

namespace App\Enums;

enum ProposalStatus: string
{
    case Submitted = 'submitted';
    case Shortlisted = 'shortlisted';
    case Interviewing = 'interviewing';
    case Hired = 'hired';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::Shortlisted => 'Shortlisted',
            self::Interviewing => 'Interviewing',
            self::Hired => 'Hired',
            self::Declined => 'Declined',
            self::Withdrawn => 'Withdrawn',
        };
    }
}
