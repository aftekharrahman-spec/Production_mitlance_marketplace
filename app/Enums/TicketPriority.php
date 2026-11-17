<?php

namespace App\Enums;

enum TicketPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Normal => 'Normal',
            self::High => 'High',
            self::Urgent => 'Urgent',
        };
    }

    /**
     * Default SLA targets in hours before configurable PlatformSetting overrides.
     *
     * @return array{first_response: int, resolution: int}
     */
    public function defaultSlaHours(): array
    {
        return match ($this) {
            self::Urgent => ['first_response' => 2, 'resolution' => 12],
            self::High => ['first_response' => 4, 'resolution' => 24],
            self::Normal => ['first_response' => 12, 'resolution' => 72],
            self::Low => ['first_response' => 24, 'resolution' => 120],
        };
    }
}
