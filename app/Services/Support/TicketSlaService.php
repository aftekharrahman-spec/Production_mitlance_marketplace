<?php

namespace App\Services\Support;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\PlatformSetting;
use App\Models\SupportTicket;
use Carbon\CarbonImmutable;

class TicketSlaService
{
    /**
     * @return array{first_response_due_at: CarbonImmutable, resolution_due_at: CarbonImmutable}
     */
    public function deadlinesFor(TicketPriority $priority, ?CarbonImmutable $from = null): array
    {
        $base = $from ?? CarbonImmutable::now();
        $rules = PlatformSetting::supportSlaRules();
        $defaults = $priority->defaultSlaHours();
        $cfg = $rules[$priority->value] ?? null;

        $firstHours = (int) ($cfg['first_response_hours'] ?? $defaults['first_response']);
        $resolutionHours = (int) ($cfg['resolution_hours'] ?? $defaults['resolution']);

        return [
            'first_response_due_at' => $base->addHours(max(1, $firstHours)),
            'resolution_due_at' => $base->addHours(max(2, $resolutionHours)),
        ];
    }

    public function slaStatus(SupportTicket $ticket): string
    {
        if (! $ticket->status->isActive()) {
            return $ticket->sla_breached_at !== null ? 'breached' : 'met';
        }

        $now = CarbonImmutable::now();

        if ($ticket->sla_breached_at !== null) {
            return 'breached';
        }

        if ($ticket->first_responded_at === null && $ticket->first_response_due_at !== null && $ticket->first_response_due_at->lte($now)) {
            return 'breached';
        }

        if ($ticket->resolution_due_at !== null && $ticket->resolution_due_at->lte($now)) {
            return 'breached';
        }

        $activeTarget = $ticket->first_responded_at === null
            ? $ticket->first_response_due_at
            : $ticket->resolution_due_at;

        if ($activeTarget !== null && $activeTarget->lte($now->addHours(2))) {
            return 'at_risk';
        }

        return 'on_track';
    }

    public function flagBreaches(): int
    {
        $now = CarbonImmutable::now();
        $flagged = 0;

        $candidates = SupportTicket::query()
            ->whereIn('status', [
                TicketStatus::Open->value,
                TicketStatus::InProgress->value,
                TicketStatus::WaitingOnCustomer->value,
                TicketStatus::WaitingOnAgent->value,
            ])
            ->whereNull('sla_breached_at')
            ->where(function ($query) use ($now) {
                $query->where(fn ($q) => $q->whereNull('first_responded_at')->where('first_response_due_at', '<=', $now))
                    ->orWhere(fn ($q) => $q->whereNull('resolved_at')->where('resolution_due_at', '<=', $now));
            })
            ->get();

        foreach ($candidates as $ticket) {
            $ticket->forceFill(['sla_breached_at' => $now])->save();
            $flagged++;
        }

        return $flagged;
    }
}
