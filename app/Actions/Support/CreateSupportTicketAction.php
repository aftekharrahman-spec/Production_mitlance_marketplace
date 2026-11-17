<?php

namespace App\Actions\Support;

use App\Enums\Permission;
use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Contract;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\Support\TicketSlaService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateSupportTicketAction
{
    public function __construct(
        private readonly TicketSlaService $slaService,
    ) {}

    /**
     * @param  array<int, UploadedFile>  $attachments
     */
    public function execute(
        User $customer,
        string $subject,
        TicketCategory $category,
        TicketPriority $priority,
        string $body,
        ?int $relatedOrderId = null,
        ?int $relatedContractId = null,
        array $attachments = [],
    ): SupportTicket {
        if ($relatedOrderId !== null) {
            $order = Order::query()->find($relatedOrderId);
            if ($order === null || ($order->buyer_id !== $customer->id && $order->seller_id !== $customer->id)) {
                throw ValidationException::withMessages([
                    'related_order_id' => 'Selected order does not belong to your account.',
                ]);
            }
        }

        if ($relatedContractId !== null) {
            $contract = Contract::query()->find($relatedContractId);
            if ($contract === null || ($contract->buyer_id !== $customer->id && $contract->seller_id !== $customer->id)) {
                throw ValidationException::withMessages([
                    'related_contract_id' => 'Selected contract does not belong to your account.',
                ]);
            }
        }

        $ticket = DB::transaction(function () use ($customer, $subject, $category, $priority, $body, $relatedOrderId, $relatedContractId, $attachments): SupportTicket {
            $now = CarbonImmutable::now();
            $deadlines = $this->slaService->deadlinesFor($priority, $now);

            $ticket = SupportTicket::query()->create([
                'ticket_number' => 'TKT-'.$now->format('Ym').'-'.strtoupper(Str::random(6)),
                'user_id' => $customer->id,
                'related_order_id' => $relatedOrderId,
                'related_contract_id' => $relatedContractId,
                'subject' => trim($subject),
                'category' => $category,
                'priority' => $priority,
                'status' => TicketStatus::Open,
                'first_response_due_at' => $deadlines['first_response_due_at'],
                'resolution_due_at' => $deadlines['resolution_due_at'],
                'last_reply_at' => $now,
            ]);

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

            $ticket->replies()->create([
                'user_id' => $customer->id,
                'author_role' => 'customer',
                'is_internal_note' => false,
                'body' => trim($body),
                'attachments' => $storedFiles !== [] ? $storedFiles : null,
            ]);

            return $ticket;
        });

        User::permission(Permission::TicketsManage->value)->get()->each(function (User $agent) use ($ticket, $customer): void {
            $agent->notify(new MarketplaceAlert(
                category: 'orders',
                title: "New Support Ticket ({$ticket->ticket_number})",
                body: "{$customer->name} opened a {$ticket->priority->label()} ticket: {$ticket->subject}",
                actionUrl: route('support.tickets.show', $ticket->id, absolute: false),
                actionLabel: 'Open Ticket',
                meta: ['support_ticket_id' => $ticket->id],
            ));
        });

        return $ticket;
    }
}
