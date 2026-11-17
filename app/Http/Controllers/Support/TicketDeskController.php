<?php

namespace App\Http\Controllers\Support;

use App\Actions\Support\ReplySupportTicketAction;
use App\Actions\Support\TransitionSupportTicketAction;
use App\Enums\Permission;
use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\CannedReply;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Presenters\SupportPresenter;
use App\Services\Support\TicketSlaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketDeskController extends Controller
{
    public function index(Request $request, TicketSlaService $slaService): Response
    {
        /** @var User $staff */
        $staff = $request->user();
        abort_unless($staff->can(Permission::TicketsManage->value), 403);

        $slaService->flagBreaches();

        $queue = $request->string('queue', 'active')->toString();
        $priorityFilter = $request->string('priority', 'all')->toString();
        $categoryFilter = $request->string('category', 'all')->toString();
        $search = trim($request->string('q')->toString());
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';

        $activeStatuses = [
            TicketStatus::Open->value,
            TicketStatus::InProgress->value,
            TicketStatus::WaitingOnCustomer->value,
            TicketStatus::WaitingOnAgent->value,
        ];

        $tickets = SupportTicket::query()
            ->when($queue === 'active', fn ($q) => $q->whereIn('status', $activeStatuses))
            ->when($queue === 'unassigned', fn ($q) => $q->whereIn('status', $activeStatuses)->whereNull('assigned_agent_id'))
            ->when($queue === 'mine', fn ($q) => $q->whereIn('status', $activeStatuses)->where('assigned_agent_id', $staff->id))
            ->when($queue === 'breached', fn ($q) => $q->whereIn('status', $activeStatuses)->whereNotNull('sla_breached_at'))
            ->when(in_array($queue, ['resolved', 'closed'], true), fn ($q) => $q->where('status', $queue))
            ->when($priorityFilter !== 'all' && $priorityFilter !== '', fn ($q) => $q->where('priority', $priorityFilter))
            ->when($categoryFilter !== 'all' && $categoryFilter !== '', fn ($q) => $q->where('category', $categoryFilter))
            ->when($search !== '', function ($q) use ($like): void {
                $q->where(fn ($sq) => $sq->where('ticket_number', 'like', $like)
                    ->orWhere('subject', 'like', $like)
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', $like)->orWhere('email', 'like', $like)));
            })
            ->with(['user:id,name,username,email', 'assignedAgent:id,name', 'relatedOrder:id,order_number', 'relatedContract:id,contract_number'])
            ->orderByDesc('sla_breached_at')
            ->orderBy('first_response_due_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('support/tickets', [
            'filters' => [
                'queue' => $queue,
                'priority' => $priorityFilter,
                'category' => $categoryFilter,
                'q' => $search,
            ],
            'summary' => [
                'active_count' => SupportTicket::query()->whereIn('status', $activeStatuses)->count(),
                'unassigned_count' => SupportTicket::query()->whereIn('status', $activeStatuses)->whereNull('assigned_agent_id')->count(),
                'mine_count' => SupportTicket::query()->whereIn('status', $activeStatuses)->where('assigned_agent_id', $staff->id)->count(),
                'breached_count' => SupportTicket::query()->whereIn('status', $activeStatuses)->whereNotNull('sla_breached_at')->count(),
            ],
            'tickets' => collect($tickets->items())->map(fn (SupportTicket $t) => SupportPresenter::ticketSummary($t))->values(),
            'pagination' => [
                'current_page' => $tickets->currentPage(),
                'last_page' => $tickets->lastPage(),
                'total' => $tickets->total(),
                'prev_url' => $tickets->previousPageUrl(),
                'next_url' => $tickets->nextPageUrl(),
            ],
            'cannedReplies' => CannedReply::query()->orderBy('title')->get()->map(fn (CannedReply $r) => SupportPresenter::cannedReply($r))->values(),
            'categories' => collect(TicketCategory::cases())->map(fn (TicketCategory $c) => ['value' => $c->value, 'label' => $c->label()])->values(),
            'priorities' => collect(TicketPriority::cases())->map(fn (TicketPriority $p) => ['value' => $p->value, 'label' => $p->label()])->values(),
        ]);
    }

    public function show(Request $request, SupportTicket $ticket): Response
    {
        Gate::authorize('manage', $ticket);

        /** @var User $staff */
        $staff = $request->user();

        $ticket->load([
            'user:id,name,username,email,status,created_at',
            'assignedAgent:id,name',
            'relatedOrder:id,order_number,gig_title,status,total_cents',
            'relatedContract:id,contract_number,title,status,agreed_amount_cents',
            'replies.author:id,name,avatar_path',
        ]);

        $agents = User::permission(Permission::TicketsManage->value)
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])
            ->values();

        return Inertia::render('support/ticket-show', [
            'ticket' => SupportPresenter::ticketSummary($ticket),
            'customerDetail' => [
                'id' => $ticket->user->id,
                'name' => $ticket->user->name,
                'username' => $ticket->user->username,
                'email' => $ticket->user->email,
                'status' => $ticket->user->status->value,
            ],
            'relatedOrderDetail' => $ticket->relatedOrder ? [
                'id' => $ticket->relatedOrder->id,
                'order_number' => $ticket->relatedOrder->order_number,
                'title' => $ticket->relatedOrder->gig_title,
                'status' => $ticket->relatedOrder->status->label(),
                'total_cents' => $ticket->relatedOrder->total_cents,
            ] : null,
            'relatedContractDetail' => $ticket->relatedContract ? [
                'id' => $ticket->relatedContract->id,
                'contract_number' => $ticket->relatedContract->contract_number,
                'title' => $ticket->relatedContract->title,
                'status' => $ticket->relatedContract->status->label(),
                'agreed_amount_cents' => $ticket->relatedContract->agreed_amount_cents,
            ] : null,
            'replies' => $ticket->replies
                ->map(fn (SupportTicketReply $r) => SupportPresenter::ticketReply($r, $staff, $ticket->id))
                ->values(),
            'cannedReplies' => CannedReply::query()
                ->where('is_active', true)
                ->orderBy('title')
                ->get()
                ->map(fn (CannedReply $r) => SupportPresenter::cannedReply($r))
                ->values(),
            'agents' => $agents,
            'statuses' => collect(TicketStatus::cases())->map(fn (TicketStatus $s) => ['value' => $s->value, 'label' => $s->label()])->values(),
            'priorities' => collect(TicketPriority::cases())->map(fn (TicketPriority $p) => ['value' => $p->value, 'label' => $p->label()])->values(),
        ]);
    }

    public function assign(Request $request, SupportTicket $ticket, TransitionSupportTicketAction $action): RedirectResponse
    {
        Gate::authorize('manage', $ticket);

        $data = $request->validate([
            'assigned_agent_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        /** @var User $staff */
        $staff = $request->user();

        $agentId = array_key_exists('assigned_agent_id', $data) && $data['assigned_agent_id'] !== null
            ? (int) $data['assigned_agent_id']
            : ($request->boolean('claim') ? $staff->id : null);

        $action->assign($ticket, $staff, $agentId);

        return back()->with('success', __("Assignment updated for {$ticket->ticket_number}."));
    }

    public function update(Request $request, SupportTicket $ticket, TransitionSupportTicketAction $action): RedirectResponse
    {
        Gate::authorize('manage', $ticket);

        $data = $request->validate([
            'status' => ['nullable', Rule::in(array_map(fn (TicketStatus $s) => $s->value, TicketStatus::cases()))],
            'priority' => ['nullable', Rule::in(array_map(fn (TicketPriority $p) => $p->value, TicketPriority::cases()))],
        ]);

        /** @var User $staff */
        $staff = $request->user();

        $action->updateStatusAndPriority(
            ticket: $ticket,
            actor: $staff,
            status: isset($data['status']) ? TicketStatus::from((string) $data['status']) : null,
            priority: isset($data['priority']) ? TicketPriority::from((string) $data['priority']) : null,
        );

        return back()->with('success', __("Updated {$ticket->ticket_number}."));
    }

    public function reply(Request $request, SupportTicket $ticket, ReplySupportTicketAction $action): RedirectResponse
    {
        Gate::authorize('manage', $ticket);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'is_internal_note' => ['nullable', 'boolean'],
            'next_status' => ['nullable', Rule::in(array_map(fn (TicketStatus $s) => $s->value, TicketStatus::cases()))],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,txt,doc,docx,zip'],
        ]);

        /** @var User $staff */
        $staff = $request->user();
        /** @var array<int, UploadedFile> $files */
        $files = $request->file('attachments', []);
        $isInternal = (bool) ($data['is_internal_note'] ?? false);

        $action->execute(
            ticket: $ticket,
            author: $staff,
            body: (string) $data['body'],
            isInternalNote: $isInternal,
            overrideStatus: isset($data['next_status']) && $data['next_status'] !== '' ? TicketStatus::from((string) $data['next_status']) : null,
            attachments: $files,
        );

        return back()->with('success', $isInternal ? __('Internal note saved.') : __('Public reply sent to customer.'));
    }

    public function downloadAttachment(SupportTicket $ticket, SupportTicketReply $reply, int $index): StreamedResponse
    {
        Gate::authorize('manage', $ticket);
        abort_unless($reply->support_ticket_id === $ticket->id, 404);

        $files = $reply->attachments ?? [];
        $file = $files[$index] ?? null;
        abort_if(! is_array($file) || empty($file['path']), 404);

        $disk = (string) $file['disk'];
        $path = (string) $file['path'];
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, (string) $file['original_name']);
    }

    public function storeCannedReply(Request $request): RedirectResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        abort_unless($staff->can(Permission::TicketsManage->value), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:100'],
            'shortcut' => ['required', 'string', 'min:2', 'max:40', 'regex:/^\/?[a-z0-9_-]+$/i', 'unique:canned_replies,shortcut'],
            'category' => ['required', 'string', 'max:40'],
            'body' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        $shortcut = str_starts_with((string) $data['shortcut'], '/')
            ? strtolower((string) $data['shortcut'])
            : '/'.strtolower((string) $data['shortcut']);

        CannedReply::query()->create([
            'title' => trim((string) $data['title']),
            'shortcut' => $shortcut,
            'category' => (string) $data['category'],
            'body' => trim((string) $data['body']),
            'is_active' => true,
            'created_by' => $staff->id,
        ]);

        return back()->with('success', __('Canned reply saved.'));
    }

    public function updateCannedReply(Request $request, CannedReply $cannedReply): RedirectResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        abort_unless($staff->can(Permission::TicketsManage->value), 403);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'min:3', 'max:100'],
            'body' => ['sometimes', 'string', 'min:10', 'max:3000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $cannedReply->fill($data)->save();

        return back()->with('success', __('Canned reply updated.'));
    }

    public function destroyCannedReply(Request $request, CannedReply $cannedReply): RedirectResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        abort_unless($staff->can(Permission::TicketsManage->value), 403);

        $cannedReply->delete();

        return back()->with('success', __('Canned reply removed.'));
    }
}
