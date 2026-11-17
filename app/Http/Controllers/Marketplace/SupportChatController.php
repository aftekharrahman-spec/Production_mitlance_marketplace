<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\SupportChatStatus;
use App\Events\SupportChatMessageSent;
use App\Http\Controllers\Controller;
use App\Models\SupportChat;
use App\Models\SupportChatMessage;
use App\Models\User;
use App\Presenters\SupportPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class SupportChatController extends Controller
{
    public function widget(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $chat = SupportChat::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [SupportChatStatus::Waiting->value, SupportChatStatus::Active->value])
            ->with(['user:id,name,username,email,last_seen_at', 'assignedAgent:id,name', 'latestMessage'])
            ->latest('id')
            ->first();

        if ($chat === null) {
            return response()->json([
                'chat' => null,
                'messages' => [],
            ]);
        }

        $chat->messages()
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => CarbonImmutable::now()]);

        $messages = $chat->messages()
            ->with('sender:id,name')
            ->orderBy('id')
            ->limit(100)
            ->get();

        return response()->json([
            'chat' => SupportPresenter::chatSummary($chat),
            'messages' => $messages->map(fn (SupportChatMessage $m) => SupportPresenter::chatMessage($m, $user))->values(),
        ]);
    }

    public function start(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:160'],
            'page_context' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'min:1', 'max:1500'],
        ]);

        $result = DB::transaction(function () use ($user, $data): array {
            $now = CarbonImmutable::now();

            $chat = SupportChat::query()
                ->where('user_id', $user->id)
                ->whereIn('status', [SupportChatStatus::Waiting->value, SupportChatStatus::Active->value])
                ->latest('id')
                ->first();

            if ($chat === null) {
                $chat = SupportChat::query()->create([
                    'chat_number' => 'SUP-'.$now->format('Ym').'-'.strtoupper(Str::random(5)),
                    'user_id' => $user->id,
                    'status' => SupportChatStatus::Waiting,
                    'subject' => isset($data['subject']) && trim((string) $data['subject']) !== ''
                        ? trim((string) $data['subject'])
                        : 'Live Support Inquiry',
                    'page_context' => isset($data['page_context']) ? trim((string) $data['page_context']) : null,
                    'last_message_at' => $now,
                ]);
            } else {
                $chat->forceFill(['last_message_at' => $now])->save();
            }

            $message = $chat->messages()->create([
                'sender_id' => $user->id,
                'sender_role' => 'user',
                'body' => trim((string) $data['body']),
            ]);

            return ['chat' => $chat, 'message' => $message];
        });

        /** @var SupportChat $chat */
        $chat = $result['chat'];
        /** @var SupportChatMessage $message */
        $message = $result['message'];

        event(new SupportChatMessageSent($chat->id, $message->id, $user->id, 'user'));

        $chat->load(['user:id,name,username,email,last_seen_at', 'assignedAgent:id,name', 'latestMessage']);
        $message->load('sender:id,name');

        return response()->json([
            'chat' => SupportPresenter::chatSummary($chat),
            'message' => SupportPresenter::chatMessage($message, $user),
        ], 201);
    }

    public function poll(Request $request, SupportChat $chat): JsonResponse
    {
        Gate::authorize('view', $chat);

        /** @var User $user */
        $user = $request->user();
        $afterId = max(0, (int) $request->integer('after_id', 0));

        $chat->messages()
            ->where('sender_id', '!=', $user->id)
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
            'messages' => $messages->map(fn (SupportChatMessage $m) => SupportPresenter::chatMessage($m, $user))->values(),
        ]);
    }

    public function sendMessage(Request $request, SupportChat $chat): JsonResponse
    {
        Gate::authorize('sendMessage', $chat);

        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:1500'],
        ]);

        $now = CarbonImmutable::now();

        $message = DB::transaction(function () use ($chat, $user, $data, $now): SupportChatMessage {
            $message = $chat->messages()->create([
                'sender_id' => $user->id,
                'sender_role' => 'user',
                'body' => trim((string) $data['body']),
            ]);

            $chat->forceFill(['last_message_at' => $now])->save();

            return $message;
        });

        event(new SupportChatMessageSent($chat->id, $message->id, $user->id, 'user'));

        $message->load('sender:id,name');

        return response()->json([
            'message' => SupportPresenter::chatMessage($message, $user),
        ], 201);
    }

    public function close(Request $request, SupportChat $chat): JsonResponse
    {
        Gate::authorize('close', $chat);

        /** @var User $user */
        $user = $request->user();
        $now = CarbonImmutable::now();

        $chat->forceFill([
            'status' => SupportChatStatus::Closed,
            'closed_at' => $now,
        ])->save();

        $chat->messages()->create([
            'sender_id' => $user->id,
            'sender_role' => 'system',
            'body' => 'Live chat closed by customer.',
        ]);

        return response()->json(['closed' => true]);
    }
}
