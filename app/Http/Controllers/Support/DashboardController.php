<?php

namespace App\Http\Controllers\Support;

use App\Enums\DisputeStatus;
use App\Enums\SupportChatStatus;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\SupportChat;
use App\Models\SupportTicket;
use App\Presenters\SupportPresenter;
use App\Services\Support\TicketSlaService;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(TicketSlaService $slaService): Response
    {
        $slaService->flagBreaches();

        $activeTicketStatuses = [
            TicketStatus::Open->value,
            TicketStatus::InProgress->value,
            TicketStatus::WaitingOnCustomer->value,
            TicketStatus::WaitingOnAgent->value,
        ];

        $openTickets = SupportTicket::query()->whereIn('status', $activeTicketStatuses)->count();
        $awaitingReply = SupportTicket::query()
            ->whereIn('status', [TicketStatus::Open->value, TicketStatus::WaitingOnAgent->value])
            ->count();

        $now = CarbonImmutable::now();
        $slaBreaches = SupportTicket::query()
            ->whereIn('status', $activeTicketStatuses)
            ->where(function ($q) use ($now): void {
                $q->whereNotNull('sla_breached_at')
                    ->orWhere(fn ($sq) => $sq->whereNull('first_responded_at')->where('first_response_due_at', '<=', $now))
                    ->orWhere(fn ($sq) => $sq->whereNull('resolved_at')->where('resolution_due_at', '<=', $now));
            })
            ->count();

        $openDisputes = Dispute::query()
            ->whereIn('status', [
                DisputeStatus::Open->value,
                DisputeStatus::UnderReview->value,
                DisputeStatus::Escalated->value,
            ])
            ->count();

        $waitingChats = SupportChat::query()
            ->whereIn('status', [SupportChatStatus::Waiting->value, SupportChatStatus::Active->value])
            ->count();

        $recentTickets = SupportTicket::query()
            ->whereIn('status', $activeTicketStatuses)
            ->with(['user:id,name,username,email', 'assignedAgent:id,name', 'relatedOrder:id,order_number', 'relatedContract:id,contract_number'])
            ->orderByDesc('sla_breached_at')
            ->orderBy('first_response_due_at')
            ->limit(5)
            ->get()
            ->map(fn (SupportTicket $t) => SupportPresenter::ticketSummary($t))
            ->values();

        $recentChats = SupportChat::query()
            ->whereIn('status', [SupportChatStatus::Waiting->value, SupportChatStatus::Active->value])
            ->with(['user:id,name,username,email,last_seen_at', 'assignedAgent:id,name', 'latestMessage'])
            ->orderByDesc('last_message_at')
            ->limit(5)
            ->get()
            ->map(fn (SupportChat $c) => SupportPresenter::chatSummary($c))
            ->values();

        return Inertia::render('support/dashboard', [
            'stats' => [
                'openTickets' => $openTickets,
                'awaitingReply' => $awaitingReply,
                'openDisputes' => $openDisputes,
                'slaBreaches' => $slaBreaches,
                'waitingChats' => $waitingChats,
            ],
            'recentTickets' => $recentTickets,
            'recentChats' => $recentChats,
        ]);
    }
}
