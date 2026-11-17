<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Issued = 'issued';
    case Refunded = 'refunded';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Issued => 'Paid Invoice',
            self::Refunded => 'Refunded',
            self::Void => 'Voided',
        };
    }
}
