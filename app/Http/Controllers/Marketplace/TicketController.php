<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Support\CreateSupportTicketAction;
use App\Actions\Support\ReplySupportTicketAction;
use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Presenters\SupportPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $tickets = SupportTicket::query()
            ->where('user_id', $user->id)
            ->with([
                'user:id,name,username,email',
                'assignedAgent:id,name',
                'relatedOrder:id,order_number',
                'relatedContract:id,contract_number',
            ])
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $recentOrders = Order::query()
            ->where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
            ->latest('id')
            ->limit(15)
            ->get(['id', 'order_number', 'gig_title'])
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'label' => "{$o->order_number} · {$o->gig_title}",
            ])
            ->values();

        $recentContracts = Contract::query()
            ->where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
            ->latest('id')
            ->limit(15)
            ->get(['id', 'contract_number', 'title'])
            ->map(fn (Contract $c) => [
                'id' => $c->id,
                'label' => "{$c->contract_number} · {$c->title}",
            ])
            ->values();

        return Inertia::render('tickets/index', [
            'tickets' => collect($tickets->items())->map(fn (SupportTicket $t) => SupportPresenter::ticketSummary($t))->values(),
            'pagination' => [
                'current_page' => $tickets->currentPage(),
                'last_page' => $tickets->lastPage(),
                'total' => $tickets->total(),
                'prev_url' => $tickets->previousPageUrl(),
                'next_url' => $tickets->nextPageUrl(),
            ],
            'options' => [
                'categories' => collect(TicketCategory::cases())->map(fn (TicketCategory $c) => ['value' => $c->value, 'label' => $c->label()])->values(),
                'priorities' => collect(TicketPriority::cases())->map(fn (TicketPriority $p) => ['value' => $p->value, 'label' => $p->label()])->values(),
                'orders' => $recentOrders,
                'contracts' => $recentContracts,
            ],
            'prefill' => [
                'order_id' => $request->filled('order_id') ? (string) $request->integer('order_id') : '',
                'contract_id' => $request->filled('contract_id') ? (string) $request->integer('contract_id') : '',
            ],
        ]);
    }

    public function store(Request $request, CreateSupportTicketAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'subject' => ['required', 'string', 'min:5', 'max:160'],
            'category' => ['required', Rule::in(array_map(fn (TicketCategory $c) => $c->value, TicketCategory::cases()))],
            'priority' => ['required', Rule::in(array_map(fn (TicketPriority $p) => $p->value, TicketPriority::cases()))],
            'body' => ['required', 'string', 'min:10', 'max:4000'],
            'related_order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'related_contract_id' => ['nullable', 'integer', 'exists:contracts,id'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,txt,doc,docx,zip'],
        ]);

        /** @var array<int, UploadedFile> $files */
        $files = $request->file('attachments', []);

        $ticket = $action->execute(
            customer: $user,
            subject: (string) $data['subject'],
            category: TicketCategory::from((string) $data['category']),
            priority: TicketPriority::from((string) $data['priority']),
            body: (string) $data['body'],
            relatedOrderId: isset($data['related_order_id']) ? (int) $data['related_order_id'] : null,
            relatedContractId: isset($data['related_contract_id']) ? (int) $data['related_contract_id'] : null,
            attachments: $files,
        );

        return redirect()->route('tickets.show', $ticket->id)->with('success', __("Ticket {$ticket->ticket_number} created."));
    }

    public function show(Request $request, SupportTicket $ticket): Response
    {
        Gate::authorize('view', $ticket);

        /** @var User $viewer */
        $viewer = $request->user();
        abort_if($ticket->user_id !== $viewer->id, 403);

        $ticket->load([
            'user:id,name,username,email',
            'assignedAgent:id,name',
            'relatedOrder:id,order_number',
            'relatedContract:id,contract_number',
            'replies' => fn ($q) => $q->where('is_internal_note', false)->with('author:id,name,avatar_path'),
        ]);

        return Inertia::render('tickets/show', [
            'ticket' => SupportPresenter::ticketSummary($ticket),
            'replies' => $ticket->replies
                ->map(fn (SupportTicketReply $r) => SupportPresenter::ticketReply($r, $viewer, $ticket->id))
                ->values(),
            'canReply' => Gate::forUser($viewer)->allows('reply', $ticket),
        ]);
    }

    public function reply(Request $request, SupportTicket $ticket, ReplySupportTicketAction $action): RedirectResponse
    {
        Gate::authorize('reply', $ticket);

        /** @var User $viewer */
        $viewer = $request->user();

        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:4000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,txt,doc,docx,zip'],
        ]);

        /** @var array<int, UploadedFile> $files */
        $files = $request->file('attachments', []);

        $action->execute(
            ticket: $ticket,
            author: $viewer,
            body: (string) $data['body'],
            isInternalNote: false,
            attachments: $files,
        );

        return back()->with('success', __('Reply added to your ticket.'));
    }

    public function downloadAttachment(SupportTicket $ticket, SupportTicketReply $reply, int $index): StreamedResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless($reply->support_ticket_id === $ticket->id && ! $reply->is_internal_note, 404);

        $files = $reply->attachments ?? [];
        $file = $files[$index] ?? null;
        abort_if(! is_array($file) || empty($file['path']), 404);

        $disk = (string) $file['disk'];
        $path = (string) $file['path'];
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, (string) $file['original_name']);
    }
}
