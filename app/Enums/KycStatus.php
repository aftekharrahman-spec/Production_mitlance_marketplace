<?php

namespace App\Enums;

enum KycStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Under Review',
            self::Approved => 'Verified',
            self::Rejected => 'Rejected',
        };
    }
}
