<?php

namespace App\Enums;

enum TicketCategory: string
{
    case BillingEscrow = 'billing_escrow';
    case OrderIssue = 'order_issue';
    case ContractDispute = 'contract_dispute';
    case AccountKyc = 'account_kyc';
    case TechnicalBug = 'technical_bug';
    case TrustSafety = 'trust_safety';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::BillingEscrow => 'Billing & Escrow',
            self::OrderIssue => 'Order Delivery & Revisions',
            self::ContractDispute => 'Contracts & Milestones',
            self::AccountKyc => 'Account & KYC Verification',
            self::TechnicalBug => 'Technical Support',
            self::TrustSafety => 'Trust & Safety Report',
            self::General => 'General Question',
        };
    }
}
