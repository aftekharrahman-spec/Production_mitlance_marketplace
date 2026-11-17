<?php

namespace App\Enums;

enum PayoutMethodType: string
{
    case StripeConnect = 'stripe_connect';
    case Paypal = 'paypal';
    case BankTransfer = 'bank_transfer';

    public function label(): string
    {
        return match ($this) {
            self::StripeConnect => 'Stripe Connect',
            self::Paypal => 'PayPal',
            self::BankTransfer => 'Bank Transfer (SWIFT / Local)',
        };
    }
}
