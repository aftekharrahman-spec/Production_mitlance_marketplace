<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\GigStatus;
use App\Enums\MessageType;
use App\Events\MessageSent;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Gig;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Presenters\InboxPresenter;
use App\Services\Messaging\MessageSafetyScanner;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InboxController extends Controller
{
    /**
     * Allowed safe extensions for marketplace chat attachments (Images, Videos, Audio, PDFs, Office Docs, Design & Archives).
     *
     * @var list<string>
     */
    public const ALLOWED_ATTACHMENT_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'avif', 'svg',
        'mp4', 'webm', 'mov', 'm4v', 'avi', 'mkv',
        'mp3', 'wav', 'ogg', 'm4a', 'aac',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'rtf', 'md', 'json', 'xml',
        'psd', 'ai', 'fig', 'sketch',
        'zip', 'rar', '7z', 'tar', 'gz',
    ];

    public function index(Request $request, ?Conversation $conversation = null): Response
    {
        /** @var User $viewer */
        $viewer = $request->user();

        if ($conversation !== null) {
            Gate::authorize('view', $conversation);
        }

        $conversations = Conversation::query()
            ->where(fn ($q) => $q->where('participant_one_id', $viewer->id)->orWhere('participant_two_id', $viewer->id))
            ->with([
                'participantOne:id,name,username,avatar_path,headline,last_seen_at',
                'participantTwo:id,name,username,avatar_path,headline,last_seen_at',
                'contextGig:id,title,slug',
                'latestMessage.customOffer.gig:id,title',
                'latestMessage.sender:id,name,avatar_path',
            ])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();

        $active = $conversation !== null
            ? ($conversations->firstWhere('id', $conversation->id) ?? $conversation->load([
                'participantOne:id,name,username,avatar_path,headline,last_seen_at',
                'participantTwo:id,name,username,avatar_path,headline,last_seen_at',
                'contextGig:id,title,slug',
            ]))
            : $conversations->first();

        $messagesPayload = [];
        $counterpartyReadId = null;

        if ($active !== null) {
            $messages = $active->messages()
                ->with(['sender:id,name,avatar_path', 'customOffer.gig:id,title'])
                ->orderBy('id')
                ->limit(120)
                ->get();

            /** @var Message|null $lastMsg */
            $lastMsg = $messages->last();
            if ($lastMsg !== null) {
                $this->markConversationRead($active, $viewer, $lastMsg->id);
            }

            $counterpartyId = $active->otherParticipantId($viewer->id);
            $counterpartyReadId = ConversationParticipant::query()
                ->where('conversation_id', $active->id)
                ->where('user_id', $counterpartyId)
                ->value('last_read_message_id');

            $messagesPayload = $messages->map(fn (Message $m) => InboxPresenter::message($m, $viewer))->values()->all();
        }

        $unreadByConv = $this->unreadCountsByConversation($viewer);

        $sellerGigs = $viewer->isSeller()
            ? $viewer->gigs()
                ->where('status', GigStatus::Active->value)
                ->orderBy('title')
                ->get(['id', 'title', 'min_price_cents'])
                ->map(fn (Gig $g) => [
                    'id' => $g->id,
                    'title' => $g->title,
                    'min_price_cents' => $g->min_price_cents ?? 500,
                ])->values()->all()
            : [];

        return Inertia::render('inbox/index', [
            'conversations' => $conversations->map(fn (Conversation $c) => InboxPresenter::threadSummary($c, $viewer, $unreadByConv))->values(),
            'activeConversation' => $active !== null ? InboxPresenter::threadSummary($active, $viewer, $unreadByConv) : null,
            'messages' => $messagesPayload,
            'counterpartyReadMessageId' => $counterpartyReadId !== null ? (int) $counterpartyReadId : null,
            'canSendCustomOffer' => $active !== null && Gate::forUser($viewer)->allows('sendOffer', $active),
            'sellerGigs' => $sellerGigs,
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        /** @var User $sender */
        $sender = $request->user();

        $data = $request->validate([
            'recipient_id' => ['nullable', 'integer', 'exists:users,id'],
            'username' => ['nullable', 'string'],
            'gig_id' => ['nullable', 'integer', 'exists:gigs,id'],
        ]);

        $recipient = ! empty($data['recipient_id'])
            ? User::marketplaceMembers()->where('status', 'active')->findOrFail((int) $data['recipient_id'])
            : User::marketplaceMembers()->where('status', 'active')->where('username', strtolower((string) ($data['username'] ?? '')))->firstOrFail();

        if ($recipient->id === $sender->id) {
            throw ValidationException::withMessages([
                'recipient' => __('You cannot start a conversation with yourself.'),
            ]);
        }

        $conversation = Conversation::forPair(
            userAId: $sender->id,
            userBId: $recipient->id,
            contextGigId: isset($data['gig_id']) ? (int) $data['gig_id'] : null,
        );

        return redirect()->route('inbox.show', $conversation);
    }

    public function sendMessage(
        Request $request,
        Conversation $conversation,
        MessageSafetyScanner $scanner,
    ): JsonResponse|RedirectResponse {
        Gate::authorize('reply', $conversation);

        /** @var User $sender */
        $sender = $request->user();

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:4000', 'required_without:attachments'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => [
                'file',
                'max:51200',
                'extensions:'.implode(',', self::ALLOWED_ATTACHMENT_EXTENSIONS),
            ],
        ]);

        $body = isset($data['body']) ? trim((string) $data['body']) : null;
        if ($body === '') {
            $body = null;
        }

        /** @var array<int, mixed> $rawFiles */
        $rawFiles = is_array($request->file('attachments', [])) ? $request->file('attachments', []) : [];
        /** @var array<int, UploadedFile> $files */
        $files = array_values(array_filter($rawFiles, fn (mixed $f): bool => $f instanceof UploadedFile));

        if ($body === null && $files === []) {
            throw ValidationException::withMessages([
                'body' => __('Please type a message or attach a file.'),
            ]);
        }

        $scan = $scanner->scan($body);

        $storedAttachments = [];
        foreach ($files as $file) {
            $path = $file->store("conversations/{$conversation->id}/attachments", 'local');
            $storedAttachments[] = [
                'disk' => 'local',
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                'mime_type' => (string) ($file->getMimeType() ?? 'application/octet-stream'),
                'size_bytes' => (int) $file->getSize(),
            ];
        }

        /** @var Message $message */
        $message = DB::transaction(function () use ($conversation, $sender, $body, $storedAttachments, $scan) {
            /** @var Message $created */
            $created = Message::query()->create([
                'conversation_id' => $conversation->id,
                'sender_id' => $sender->id,
                'type' => MessageType::Text,
                'body' => $body,
                'attachments' => $storedAttachments !== [] ? $storedAttachments : null,
                'is_flagged' => $scan['is_flagged'],
                'flag_reasons' => $scan['reasons'] !== [] ? $scan['reasons'] : null,
            ]);

            $conversation->forceFill([
                'last_message_id' => $created->id,
                'last_message_at' => $created->created_at ?? CarbonImmutable::now(),
            ])->save();

            $this->markConversationRead($conversation, $sender, $created->id);

            return $created;
        });

        $message->load(['sender:id,name,avatar_path', 'customOffer.gig:id,title']);

        MessageSent::dispatch($conversation->id, $message->id, $sender->id, $message->type->value);

        $recipient = User::query()->find($conversation->otherParticipantId($sender->id));
        $recipient?->notify(new MarketplaceAlert(
            category: 'messages',
            title: "New message from {$sender->name}",
            body: $body !== null ? mb_strimwidth($body, 0, 120, '...') : 'Sent an attachment in Mitlance Inbox.',
            actionUrl: route('inbox.show', $conversation, absolute: false),
            actionLabel: 'Reply in Inbox',
            meta: ['conversation_id' => $conversation->id, 'message_id' => $message->id],
        ));

        if ($request->wantsJson()) {
            return response()->json([
                'message' => InboxPresenter::message($message, $sender),
            ], 201);
        }

        return back();
    }

    public function poll(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('view', $conversation);

        /** @var User $viewer */
        $viewer = $request->user();
        $afterId = max(0, (int) $request->integer('after_id', 0));

        $newMessages = $conversation->messages()
            ->where('id', '>', $afterId)
            ->with(['sender:id,name,avatar_path', 'customOffer.gig:id,title'])
            ->orderBy('id')
            ->get();

        /** @var Message|null $latest */
        $latest = $newMessages->last();
        if ($latest !== null) {
            $this->markConversationRead($conversation, $viewer, $latest->id);
        }

        $counterpartyId = $conversation->otherParticipantId($viewer->id);
        $counterparty = User::query()->find($counterpartyId, ['id', 'last_seen_at']);
        $counterpartyReadId = ConversationParticipant::query()
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $counterpartyId)
            ->value('last_read_message_id');

        return response()->json([
            'messages' => $newMessages->map(fn (Message $m) => InboxPresenter::message($m, $viewer))->values(),
            'counterparty_read_message_id' => $counterpartyReadId !== null ? (int) $counterpartyReadId : null,
            'other_is_online' => $counterparty?->isOnline() ?? false,
        ]);
    }

    public function markRead(Request $request, Conversation $conversation): JsonResponse|RedirectResponse
    {
        Gate::authorize('view', $conversation);

        /** @var User $viewer */
        $viewer = $request->user();
        if ($conversation->last_message_id !== null) {
            $this->markConversationRead($conversation, $viewer, $conversation->last_message_id);
        }

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return back();
    }

    public function previewAttachment(
        Request $request,
        Conversation $conversation,
        Message $message,
        int $index,
    ): HttpResponse|StreamedResponse {
        Gate::authorize('view', $conversation);
        abort_unless($message->conversation_id === $conversation->id, 404);

        $files = $message->attachments ?? [];
        $file = $files[$index] ?? null;

        abort_if(! is_array($file) || empty($file['path']), 404);

        $disk = (string) $file['disk'];
        $path = (string) $file['path'];
        abort_unless(Storage::disk($disk)->exists($path), 404);

        $size = (int) $file['size_bytes'];
        $mime = (string) $file['mime_type'];
        $safeName = str_replace(['"', "\r", "\n"], '', (string) $file['original_name']);
        $etag = '"msg-'.$message->id.'-att-'.$index.'-'.$size.'"';

        $rangeHeader = $request->header('Range');
        $ifNoneMatch = trim((string) $request->header('If-None-Match', ''));
        if ($rangeHeader === null && $ifNoneMatch !== '' && $ifNoneMatch === $etag) {
            return response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => 'private, max-age=86400, immutable',
            ]);
        }

        // Prevent inline SVG script execution by forcing SVG to text/plain or attachment if needed, while images/videos/PDFs stream inline
        $disposition = str_contains(strtolower($mime), 'svg') ? 'attachment' : 'inline';

        $baseHeaders = [
            'Content-Type' => $mime,
            'Content-Disposition' => "{$disposition}; filename=\"{$safeName}\"",
            'Accept-Ranges' => 'bytes',
            'ETag' => $etag,
            'Cache-Control' => 'private, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (is_string($rangeHeader) && preg_match('/bytes=(\d*)-(\d*)/i', $rangeHeader, $matches) && $size > 0) {
            $start = $matches[1] !== '' ? (int) $matches[1] : 0;
            $end = $matches[2] !== '' ? min($size - 1, (int) $matches[2]) : ($size - 1);

            if ($start > $end || $start >= $size) {
                return response('', 416, [
                    ...$baseHeaders,
                    'Content-Range' => "bytes */{$size}",
                ]);
            }

            $length = ($end - $start) + 1;
            $fullPath = Storage::disk($disk)->path($path);

            return response()->stream(function () use ($fullPath, $start, $length): void {
                $handle = @fopen($fullPath, 'rb');
                if ($handle === false) {
                    return;
                }
                try {
                    fseek($handle, $start);
                    $remaining = $length;
                    while ($remaining > 0 && ! feof($handle)) {
                        $chunk = fread($handle, min(65536, $remaining));
                        if ($chunk === false || $chunk === '') {
                            break;
                        }
                        echo $chunk;
                        $remaining -= strlen($chunk);
                        if (ob_get_level() > 0) {
                            @ob_flush();
                        }
                        flush();
                    }
                } finally {
                    fclose($handle);
                }
            }, 206, [
                ...$baseHeaders,
                'Content-Length' => (string) $length,
                'Content-Range' => "bytes {$start}-{$end}/{$size}",
            ]);
        }

        return response()->stream(function () use ($disk, $path): void {
            $stream = Storage::disk($disk)->readStream($path);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            ...$baseHeaders,
            'Content-Length' => (string) $size,
        ]);
    }

    public function downloadAttachment(Conversation $conversation, Message $message, int $index): StreamedResponse
    {
        Gate::authorize('view', $conversation);
        abort_unless($message->conversation_id === $conversation->id, 404);

        $files = $message->attachments ?? [];
        $file = $files[$index] ?? null;

        abort_if(! is_array($file) || empty($file['path']), 404);

        $disk = $file['disk'];
        $path = $file['path'];
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, $file['original_name']);
    }

    private function markConversationRead(Conversation $conversation, User $viewer, int $messageId): void
    {
        $participant = ConversationParticipant::query()->firstOrCreate([
            'conversation_id' => $conversation->id,
            'user_id' => $viewer->id,
        ]);

        if ($participant->last_read_message_id === null || $participant->last_read_message_id < $messageId) {
            $participant->forceFill([
                'last_read_message_id' => $messageId,
                'last_read_at' => CarbonImmutable::now(),
            ])->save();
        }
    }

    /**
     * @return array<int, int>
     */
    private function unreadCountsByConversation(User $viewer): array
    {
        /** @var array<int, int> */
        return ConversationParticipant::query()
            ->where('conversation_participants.user_id', $viewer->id)
            ->join('messages', 'messages.conversation_id', '=', 'conversation_participants.conversation_id')
            ->where('messages.sender_id', '!=', $viewer->id)
            ->whereRaw('messages.id > COALESCE(conversation_participants.last_read_message_id, 0)')
            ->groupBy('conversation_participants.conversation_id')
            ->selectRaw('conversation_participants.conversation_id as conv_id, COUNT(messages.id) as total')
            ->pluck('total', 'conv_id')
            ->map(fn (mixed $v): int => (int) $v)
            ->all();
    }
}
