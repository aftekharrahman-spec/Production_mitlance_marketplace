<?php

namespace App\Http\Controllers\Support;

use App\Actions\Support\CreateSupportTicketAction;
use App\Enums\Permission;
use App\Enums\SupportChatStatus;
use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Events\SupportChatMessageSent;
use App\Http\Controllers\Controller;
use App\Models\CannedReply;
use App\Models\SupportChat;
use App\Models\SupportChatMessage;
use App\Models\User;
use App\Presenters\SupportPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LiveChatDeskController extends Controller
{
    public function index(Request $request, ?SupportChat $chat = null): Response
    {
        /** @var User $staff */
        $staff = $request->user();
        abort_unless($staff->can(Permission::TicketsManage->value), 403);

        $chats = SupportChat::query()
            ->with(['user:id,name,username,email,last_seen_at', 'assignedAgent:id,name', 'latestMessage'])
            ->orderByRaw("CASE WHEN status = 'waiting' THEN 0 WHEN status = 'active' THEN 1 ELSE 2 END")
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(60)
            ->get();

        $active = $chat !== null
            ? ($chats->firstWhere('id', $chat->id) ?? $chat->load(['user:id,name,username,email,last_seen_at', 'assignedAgent:id,name', 'latestMessage']))
            : $chats->first();

        $messages = [];
        if ($active !== null) {
            $active->messages()
                ->where('sender_role', 'user')
                ->whereNull('read_at')
                ->update(['read_at' => CarbonImmutable::now()]);

            $messages = $active->messages()
                ->with('sender:id,name')
                ->orderBy('id')
                ->limit(150)
                ->get()
                ->map(fn (SupportChatMessage $m) => SupportPresenter::chatMessage($m, $staff))
                ->values()
                ->all();
        }

        return Inertia::render('support/chat', [
            'chats' => $chats->map(fn (SupportChat $c) => SupportPresenter::chatSummary($c))->values(),
            'activeChat' => $active !== null ? SupportPresenter::chatSummary($active) : null,
            'messages' => $messages,
            'cannedReplies' => CannedReply::query()
                ->where('is_active', true)
                ->orderBy('title')
                ->get()
                ->map(fn (CannedReply $r) => SupportPresenter::cannedReply($r))
                ->values(),
        ]);
    }

    public function claim(Request $request, SupportChat $chat): RedirectResponse
    {
        Gate::authorize('manage', $chat);

        /** @var User $staff */
        $staff = $request->user();

        if ($chat->status === SupportChatStatus::Closed) {
            return back()->with('error', __('Closed chats cannot be claimed.'));
        }

        $now = CarbonImmutable::now();

        DB::transaction(function () use ($chat, $staff, $now): void {
            $chat->forceFill([
                'assigned_agent_id' => $staff->id,
                'status' => SupportChatStatus::Active,
                'last_message_at' => $now,
            ])->save();

            $chat->messages()->create([
                'sender_id' => $staff->id,
                'sender_role' => 'system',
                'body' => "{$staff->name} joined the live chat.",
            ]);
        });

        return redirect()->route('support.chat.show', $chat->id)->with('success', __('Chat claimed.'));
    }

    public function poll(Request $request, SupportChat $chat): JsonResponse
    {
        Gate::authorize('manage', $chat);

        /** @var User $staff */
        $staff = $request->user();
        $afterId = max(0, (int) $request->integer('after_id', 0));

        $chat->messages()
            ->where('sender_role', 'user')
            ->whereNull('read_at')
            ->update(['read_at' => CarbonImmutable::now()]);

        $chat->load(['user:id,name,username,email,last_seen_at', 'assignedAgent:id,name', 'latestMessage']);

        $messages = $chat->messages()
            ->where('id', '>', $afterId)
            ->with('sender:id,name')
            ->orderBy('id')
            ->get();

        return response()->json([
            'chat' => SupportPresenter::chatSummary($chat),
            'messages' => $messages->map(fn (SupportChatMessage $m) => SupportPresenter::chatMessage($m, $staff))->values(),
        ]);
    }

    public function sendMessage(Request $request, SupportChat $chat): JsonResponse
    {
        Gate::authorize('sendMessage', $chat);

        /** @var User $staff */
        $staff = $request->user();

        $data = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        $now = CarbonImmutable::now();

        $message = DB::transaction(function () use ($chat, $staff, $data, $now): SupportChatMessage {
            $chat->forceFill([
                'assigned_agent_id' => $chat->assigned_agent_id ?? $staff->id,
                'status' => SupportChatStatus::Active,
                'last_message_at' => $now,
            ])->save();

            return $chat->messages()->create([
                'sender_id' => $staff->id,
                'sender_role' => 'agent',
                'body' => trim((string) $data['body']),
            ]);
        });

        event(new SupportChatMessageSent($chat->id, $message->id, $staff->id, 'agent'));

        $message->load('sender:id,name');

        return response()->json([
            'message' => SupportPresenter::chatMessage($message, $staff),
        ], 201);
    }

    public function close(Request $request, SupportChat $chat): RedirectResponse
    {
        Gate::authorize('close', $chat);

        /** @var User $staff */
        $staff = $request->user();
        $now = CarbonImmutable::now();

        DB::transaction(function () use ($chat, $staff, $now): void {
            $chat->forceFill([
                'status' => SupportChatStatus::Closed,
                'closed_at' => $now,
            ])->save();

            $chat->messages()->create([
                'sender_id' => $staff->id,
                'sender_role' => 'system',
                'body' => "Session closed by {$staff->name}.",
            ]);
        });

        return back()->with('success', __("Live chat {$chat->chat_number} closed."));
    }

    public function convertToTicket(Request $request, SupportChat $chat, CreateSupportTicketAction $action): RedirectResponse
    {
        Gate::authorize('manage', $chat);

        /** @var User $staff */
        $staff = $request->user();
        $chat->load(['user', 'messages.sender:id,name']);

        $transcript = $chat->messages
            ->map(fn (SupportChatMessage $m) => '['.$m->sender->name.' · '.$m->sender_role.']: '.$m->body)
            ->implode("\n");

        $ticket = $action->execute(
            customer: $chat->user,
            subject: ($chat->subject ?: 'Live Support Follow-Up')." ({$chat->chat_number})",
            category: TicketCategory::General,
            priority: TicketPriority::Normal,
            body: $transcript !== '' ? "Converted from Live Chat {$chat->chat_number}:\n\n{$transcript}" : "Converted from Live Chat {$chat->chat_number}.",
        );

        $ticket->forceFill([
            'assigned_agent_id' => $staff->id,
            'status' => TicketStatus::InProgress,
        ])->save();

        $chat->messages()->create([
            'sender_id' => $staff->id,
            'sender_role' => 'system',
            'body' => "Converted to Support Ticket {$ticket->ticket_number} by {$staff->name}.",
        ]);

        return redirect()->route('support.tickets.show', $ticket->id)->with('success', __("Converted live chat to ticket {$ticket->ticket_number}."));
    }
}
