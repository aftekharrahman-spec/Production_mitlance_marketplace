<?php

namespace App\Enums;

enum GigStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Active = 'active';
    case RequiresModification = 'requires_modification';
    case Paused = 'paused';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::PendingReview => 'Pending Review',
            self::Active => 'Active',
            self::RequiresModification => 'Needs Changes',
            self::Paused => 'Paused',
            self::Rejected => 'Rejected',
        };
    }

    public function countsTowardLimit(): bool
    {
        return in_array($this, [
            self::Draft,
            self::PendingReview,
            self::Active,
            self::RequiresModification,
            self::Paused,
        ], true);
    }

    public function isPubliclyVisible(): bool
    {
        return $this === self::Active;
    }

    public function canTogglePause(): bool
    {
        return in_array($this, [self::Active, self::Paused], true);
    }
}
