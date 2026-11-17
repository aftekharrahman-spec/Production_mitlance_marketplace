<?php

namespace App\Actions\Support;

use App\Enums\TicketStatus;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReplySupportTicketAction
{
    /**
     * @param  array<int, UploadedFile>  $attachments
     */
    public function execute(
        SupportTicket $ticket,
        User $author,
        string $body,
        bool $isInternalNote = false,
        ?TicketStatus $overrideStatus = null,
        array $attachments = [],
    ): SupportTicketReply {
        $isStaff = $author->isStaff();

        if ($isInternalNote && ! $isStaff) {
            abort(403, 'Only support staff can post internal ticket notes.');
        }

        if (! $isStaff && $ticket->status === TicketStatus::Closed) {
            throw ValidationException::withMessages([
                'body' => 'Closed tickets cannot receive new replies. Please open a new support ticket.',
            ]);
        }

        $reply = DB::transaction(function () use ($ticket, $author, $body, $isInternalNote, $overrideStatus, $attachments, $isStaff): SupportTicketReply {
            $now = CarbonImmutable::now();

            $storedFiles = [];
            foreach ($attachments as $file) {
                $path = $file->store("support-tickets/{$ticket->id}", 'local');
                $storedFiles[] = [
                    'disk' => 'local',
                    'path' => (string) $path,
                    'original_name' => $file->getClientOriginalName(),
                    'size_bytes' => (int) ($file->getSize() ?: 0),
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                ];
            }

            $reply = $ticket->replies()->create([
                'user_id' => $author->id,
                'author_role' => $isStaff ? 'agent' : 'customer',
                'is_internal_note' => $isInternalNote,
                'body' => trim($body),
                'attachments' => $storedFiles !== [] ? $storedFiles : null,
            ]);

            if (! $isInternalNote) {
                $updates = ['last_reply_at' => $now];

                if ($isStaff) {
                    if ($ticket->assigned_agent_id === null) {
                        $updates['assigned_agent_id'] = $author->id;
                    }
                    if ($ticket->first_responded_at === null) {
                        $updates['first_responded_at'] = $now;
                    }
                    $nextStatus = $overrideStatus ?? TicketStatus::WaitingOnCustomer;
                    $updates['status'] = $nextStatus;
                    if ($nextStatus === TicketStatus::Resolved) {
                        $updates['resolved_at'] = $ticket->resolved_at ?? $now;
                    } elseif ($nextStatus === TicketStatus::Closed) {
                        $updates['resolved_at'] = $ticket->resolved_at ?? $now;
                        $updates['closed_at'] = $now;
                    }
                } else {
                    $updates['status'] = TicketStatus::WaitingOnAgent;
                    if ($ticket->status === TicketStatus::Resolved) {
                        $updates['resolved_at'] = null;
                    }
                }

                $ticket->forceFill($updates)->save();
            }

            return $reply;
        });

        if (! $isInternalNote) {
            if ($isStaff) {
                $ticket->user->notify(new MarketplaceAlert(
                    category: 'orders',
                    title: "Support Replied ({$ticket->ticket_number})",
                    body: 'A support agent responded to your ticket: '.mb_substr(trim($body), 0, 120),
                    actionUrl: route('tickets.show', $ticket->id, absolute: false),
                    actionLabel: 'View Ticket',
                    meta: ['support_ticket_id' => $ticket->id],
                ));
            } elseif ($ticket->assignedAgent !== null) {
                $ticket->assignedAgent->notify(new MarketplaceAlert(
                    category: 'orders',
                    title: "Customer Replied ({$ticket->ticket_number})",
                    body: "{$author->name} replied to ticket {$ticket->ticket_number}.",
                    actionUrl: route('support.tickets.show', $ticket->id, absolute: false),
                    actionLabel: 'Open Ticket',
                    meta: ['support_ticket_id' => $ticket->id],
                ));
            }
        }

        return $reply;
    }
}
