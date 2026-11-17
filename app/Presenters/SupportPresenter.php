<?php

namespace App\Presenters;

use App\Models\CannedReply;
use App\Models\SupportChat;
use App\Models\SupportChatMessage;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Services\Support\TicketSlaService;

class SupportPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function ticketSummary(SupportTicket $ticket): array
    {
        /** @var TicketSlaService $sla */
        $sla = app(TicketSlaService::class);

        return [
            'id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'subject' => $ticket->subject,
            'category' => $ticket->category->value,
            'category_label' => $ticket->category->label(),
            'priority' => $ticket->priority->value,
            'priority_label' => $ticket->priority->label(),
            'status' => $ticket->status->value,
            'status_label' => $ticket->status->label(),
            'sla_status' => $sla->slaStatus($ticket),
            'first_response_due_at' => $ticket->first_response_due_at?->toIso8601String(),
            'first_responded_at' => $ticket->first_responded_at?->toIso8601String(),
            'resolution_due_at' => $ticket->resolution_due_at?->toIso8601String(),
            'resolved_at' => $ticket->resolved_at?->toIso8601String(),
            'sla_breached_at' => $ticket->sla_breached_at?->toIso8601String(),
            'last_reply_at' => $ticket->last_reply_at?->toIso8601String(),
            'created_at' => $ticket->created_at?->toIso8601String(),
            'customer' => [
                'id' => $ticket->user->id,
                'name' => $ticket->user->name,
                'username' => $ticket->user->username,
                'email' => $ticket->user->email,
            ],
            'assigned_agent' => $ticket->assignedAgent ? [
                'id' => $ticket->assignedAgent->id,
                'name' => $ticket->assignedAgent->name,
            ] : null,
            'related_order' => $ticket->relatedOrder ? [
                'id' => $ticket->relatedOrder->id,
                'order_number' => $ticket->relatedOrder->order_number,
            ] : null,
            'related_contract' => $ticket->relatedContract ? [
                'id' => $ticket->relatedContract->id,
                'contract_number' => $ticket->relatedContract->contract_number,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function ticketReply(SupportTicketReply $reply, User $viewer, int $ticketId): array
    {
        $downloadRoute = $viewer->isStaff() ? 'support.tickets.attachments.download' : 'tickets.attachments.download';

        return [
            'id' => $reply->id,
            'author_id' => $reply->user_id,
            'author_name' => $reply->author->name,
            'author_avatar' => $reply->author->avatar,
            'author_role' => $reply->author_role,
            'is_internal_note' => $reply->is_internal_note,
            'is_mine' => $reply->user_id === $viewer->id,
            'body' => $reply->body,
            'attachments' => collect($reply->attachments ?? [])->map(fn (array $f, int $idx) => [
                'original_name' => $f['original_name'],
                'size_bytes' => $f['size_bytes'],
                'mime_type' => $f['mime_type'],
                'download_url' => route($downloadRoute, [
                    'ticket' => $ticketId,
                    'reply' => $reply->id,
                    'index' => $idx,
                ]),
            ])->values()->all(),
            'created_at' => $reply->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function cannedReply(CannedReply $reply): array
    {
        return [
            'id' => $reply->id,
            'title' => $reply->title,
            'shortcut' => $reply->shortcut,
            'category' => $reply->category,
            'body' => $reply->body,
            'is_active' => $reply->is_active,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function chatSummary(SupportChat $chat): array
    {
        /** @var SupportChatMessage|null $latest */
        $latest = $chat->latestMessage;

        return [
            'id' => $chat->id,
            'chat_number' => $chat->chat_number,
            'status' => $chat->status->value,
            'status_label' => $chat->status->label(),
            'subject' => $chat->subject ?? 'Live Support Chat',
            'page_context' => $chat->page_context,
            'last_message_preview' => $latest !== null ? $latest->body : '',
            'last_message_at' => $chat->last_message_at?->toIso8601String(),
            'customer' => [
                'id' => $chat->user->id,
                'name' => $chat->user->name,
                'username' => $chat->user->username,
                'email' => $chat->user->email,
                'is_online' => $chat->user->isOnline(),
            ],
            'assigned_agent' => $chat->assignedAgent ? [
                'id' => $chat->assignedAgent->id,
                'name' => $chat->assignedAgent->name,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function chatMessage(SupportChatMessage $message, User $viewer): array
    {
        return [
            'id' => $message->id,
            'support_chat_id' => $message->support_chat_id,
            'sender_id' => $message->sender_id,
            'sender_name' => $message->sender->name,
            'sender_role' => $message->sender_role,
            'is_mine' => $message->sender_id === $viewer->id,
            'body' => $message->body,
            'read_at' => $message->read_at?->toIso8601String(),
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }
}
