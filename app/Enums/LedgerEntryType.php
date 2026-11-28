<?php

namespace App\Enums;

enum LedgerEntryType: string
{
    case PaymentCapture = 'payment_capture';
    case EscrowRelease = 'escrow_release';
    case PlatformFee = 'platform_fee';
    case EscrowRefund = 'escrow_refund';
    case ConnectsPurchase = 'connects_purchase';
    case BidcoinPurchase = 'bidcoin_purchase';
    case ClearanceSettled = 'clearance_settled';
    case WithdrawalHold = 'withdrawal_hold';
    case WithdrawalPaid = 'withdrawal_paid';
    case WithdrawalReversed = 'withdrawal_reversed';

    public function label(): string
    {
        return match ($this) {
            self::PaymentCapture => 'Buyer Payment Captured',
            self::EscrowRelease => 'Escrow Released to Seller',
            self::PlatformFee => 'Platform Fee & Commission',
            self::EscrowRefund => 'Escrow Refunded to Buyer',
            self::ConnectsPurchase => 'Connects Credit Pack Purchase',
            self::BidcoinPurchase => 'Bidcoin Pack Purchase',
            self::ClearanceSettled => 'Cleared to Available Balance',
            self::WithdrawalHold => 'Withdrawal Requested (Hold)',
            self::WithdrawalPaid => 'Withdrawal Paid Out',
            self::WithdrawalReversed => 'Withdrawal Reversed to Available',
        };
    }
}
