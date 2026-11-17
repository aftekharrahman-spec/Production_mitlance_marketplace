<?php

namespace App\Actions\Support;

use App\Enums\Permission;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\AuditLogger;
use App\Services\Support\TicketSlaService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class TransitionSupportTicketAction
{
    public function __construct(
        private readonly TicketSlaService $slaService,
        private readonly AuditLogger $audit,
    ) {}

    public function assign(SupportTicket $ticket, User $actor, ?int $agentId): SupportTicket
    {
        abort_unless($actor->can(Permission::TicketsManage->value), 403);

        if ($agentId !== null) {
            $agent = User::query()->find($agentId);
            if ($agent === null || ! $agent->can(Permission::TicketsManage->value)) {
                throw ValidationException::withMessages([
                    'assigned_agent_id' => 'Assigned user must be a support agent or admin.',
                ]);
            }
        }

        $nextStatus = $ticket->status === TicketStatus::Open && $agentId !== null
            ? TicketStatus::InProgress
            : $ticket->status;

        $ticket->forceFill([
            'assigned_agent_id' => $agentId,
            'status' => $nextStatus,
        ])->save();

        $this->audit->log(
            action: 'support.ticket.assigned',
            summary: "Assigned ticket {$ticket->ticket_number}",
            actor: $actor,
            auditable: $ticket,
            metadata: ['assigned_agent_id' => $agentId],
        );

        return $ticket;
    }

    public function updateStatusAndPriority(
        SupportTicket $ticket,
        User $actor,
        ?TicketStatus $status = null,
        ?TicketPriority $priority = null,
    ): SupportTicket {
        abort_unless($actor->can(Permission::TicketsManage->value), 403);

        $now = CarbonImmutable::now();
        $updates = [];

        if ($priority !== null && $priority !== $ticket->priority) {
            $updates['priority'] = $priority;
            if ($ticket->first_responded_at === null) {
                $base = $ticket->created_at ? CarbonImmutable::instance($ticket->created_at) : $now;
                $deadlines = $this->slaService->deadlinesFor($priority, $base);
                $updates['first_response_due_at'] = $deadlines['first_response_due_at'];
                $updates['resolution_due_at'] = $deadlines['resolution_due_at'];
            }
        }

        if ($status !== null && $status !== $ticket->status) {
            $updates['status'] = $status;
            if ($status === TicketStatus::Resolved) {
                $updates['resolved_at'] = $ticket->resolved_at ?? $now;
            } elseif ($status === TicketStatus::Closed) {
                $updates['resolved_at'] = $ticket->resolved_at ?? $now;
                $updates['closed_at'] = $now;
            } elseif ($status->isActive()) {
                $updates['closed_at'] = null;
            }
        }

        if ($updates !== []) {
            $ticket->forceFill($updates)->save();

            $this->audit->log(
                action: 'support.ticket.updated',
                summary: "Updated ticket {$ticket->ticket_number}",
                actor: $actor,
                auditable: $ticket,
                metadata: [
                    'status' => $ticket->status->value,
                    'priority' => $ticket->priority->value,
                ],
            );

            if ($status === TicketStatus::Resolved || $status === TicketStatus::Closed) {
                $ticket->user->notify(new MarketplaceAlert(
                    category: 'orders',
                    title: "Ticket {$status->label()} ({$ticket->ticket_number})",
                    body: "Your support ticket \"{$ticket->subject}\" has been marked as {$status->label()}.",
                    actionUrl: route('tickets.show', $ticket->id, absolute: false),
                    actionLabel: 'View Ticket',
                    meta: ['support_ticket_id' => $ticket->id],
                ));
            }
        }

        return $ticket;
    }
}
