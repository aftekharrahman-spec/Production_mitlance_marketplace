<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FlaggedMessageController extends Controller
{
    public function index(Request $request): Response
    {
        $statusFilter = $request->string('status', 'pending')->toString();

        $messages = Message::query()
            ->where('is_flagged', true)
            ->when($statusFilter === 'pending', fn ($q) => $q->whereNull('flagged_reviewed_at'))
            ->when($statusFilter === 'reviewed', fn ($q) => $q->whereNotNull('flagged_reviewed_at'))
            ->with([
                'sender:id,name,username,email',
                'reviewer:id,name',
                'conversation.participantOne:id,name,username',
                'conversation.participantTwo:id,name,username',
            ])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('admin/messages/flagged', [
            'statusFilter' => $statusFilter,
            'pendingCount' => Message::query()->where('is_flagged', true)->whereNull('flagged_reviewed_at')->count(),
            'messages' => collect($messages->items())->map(function (Message $msg) {
                $other = $msg->conversation->participant_one_id === $msg->sender_id
                    ? $msg->conversation->participantTwo
                    : $msg->conversation->participantOne;

                return [
                    'id' => $msg->id,
                    'body' => $msg->body,
                    'type' => $msg->type->value,
                    'flag_reasons' => $msg->flag_reasons ?? [],
                    'flag_resolution' => $msg->flag_resolution,
                    'reviewed_at' => $msg->flagged_reviewed_at?->toIso8601String(),
                    'reviewer_name' => $msg->reviewer?->name,
                    'created_at' => $msg->created_at?->toIso8601String(),
                    'sender' => [
                        'id' => $msg->sender->id,
                        'name' => $msg->sender->name,
                        'username' => $msg->sender->username,
                        'email' => $msg->sender->email,
                    ],
                    'recipient' => [
                        'id' => $other->id,
                        'name' => $other->name,
                        'username' => $other->username,
                    ],
                ];
            })->values(),
            'pagination' => [
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
                'total' => $messages->total(),
                'prev_url' => $messages->previousPageUrl(),
                'next_url' => $messages->nextPageUrl(),
            ],
        ]);
    }

    public function resolve(Request $request, Message $message): RedirectResponse
    {
        abort_unless($message->is_flagged, 404);

        $data = $request->validate([
            'resolution' => ['required', Rule::in(['dismissed', 'warned'])],
        ]);

        /** @var User $staff */
        $staff = $request->user();
        $resolution = (string) $data['resolution'];

        $message->forceFill([
            'flagged_reviewed_at' => CarbonImmutable::now(),
            'flagged_reviewed_by' => $staff->id,
            'flag_resolution' => $resolution,
        ])->save();

        if ($resolution === 'warned') {
            $sender = User::query()->find($message->sender_id);
            $sender?->notify(new MarketplaceAlert(
                category: 'messages',
                title: 'Platform Safety Reminder',
                body: 'Sharing off-platform contact details or soliciting outside payments violates Hirely Terms of Service and Escrow Protection.',
                actionUrl: '/inbox',
                actionLabel: 'Review Guidelines',
                meta: ['message_id' => $message->id],
            ));
        }

        return back()->with('success', $resolution === 'warned' ? __('Safety warning sent and flag resolved.') : __('Flag dismissed.'));
    }
}
