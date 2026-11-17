<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case RequiresAction = 'requires_action';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::RequiresAction => 'Requires Action',
            self::Succeeded => 'Captured',
            self::Failed => 'Failed',
            self::Refunded => 'Refunded',
        };
    }
}
