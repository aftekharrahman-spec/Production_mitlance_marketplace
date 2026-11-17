<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case RequirementsPending = 'requirements_pending';
    case InProgress = 'in_progress';
    case Delivered = 'delivered';
    case RevisionRequested = 'revision_requested';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Disputed = 'disputed';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'Pending Payment',
            self::RequirementsPending => 'Awaiting Requirements',
            self::InProgress => 'In Progress',
            self::Delivered => 'Delivered',
            self::RevisionRequested => 'Revision Requested',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::Disputed => 'Disputed',
        };
    }

    public function isActive(): bool
    {
        return match ($this) {
            self::RequirementsPending, self::InProgress, self::Delivered, self::RevisionRequested => true,
            default => false,
        };
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Completed, self::Cancelled => true,
            default => false,
        };
    }

    /**
     * @return list<self>
     */
    public static function activeValues(): array
    {
        return [
            self::RequirementsPending,
            self::InProgress,
            self::Delivered,
            self::RevisionRequested,
        ];
    }
}
