<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Disputes\OpenDisputeAction;
use App\Actions\Disputes\WithdrawDisputeAction;
use App\Enums\DisputeStatus;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\Dispute;
use App\Models\DisputeEvidence;
use App\Models\Order;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DisputeController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $disputes = Dispute::query()
            ->where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
            ->with([
                'buyer:id,name,username',
                'seller:id,name,username',
                'order:id,order_number,gig_title',
                'contract:id,contract_number,title',
                'milestone:id,title',
            ])
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('disputes/index', [
            'disputes' => collect($disputes->items())->map(fn (Dispute $d) => [
                'id' => $d->id,
                'dispute_number' => $d->dispute_number,
                'status' => $d->status->value,
                'status_label' => $d->status->label(),
                'reason_category' => $d->reason_category,
                'summary' => $d->summary,
                'escrow_amount_cents' => $d->escrow_amount_cents,
                'resolution_label' => $d->resolution_type?->label(),
                'target_label' => $d->order !== null
                    ? "Order {$d->order->order_number}"
                    : ($d->contract !== null ? "Contract {$d->contract->contract_number}" : 'Case'),
                'target_title' => $d->order !== null
                    ? $d->order->gig_title
                    : ($d->milestone !== null ? $d->milestone->title : ($d->contract !== null ? $d->contract->title : 'Project')),
                'counterparty_name' => $d->buyer_id === $user->id ? $d->seller->name : $d->buyer->name,
                'created_at' => $d->created_at?->toIso8601String(),
            ])->values(),
            'pagination' => [
                'current_page' => $disputes->currentPage(),
                'last_page' => $disputes->lastPage(),
                'total' => $disputes->total(),
                'prev_url' => $disputes->previousPageUrl(),
                'next_url' => $disputes->nextPageUrl(),
            ],
        ]);
    }

    public function show(Request $request, Dispute $dispute): Response
    {
        Gate::authorize('view', $dispute);

        /** @var User $viewer */
        $viewer = $request->user();

        $dispute->load([
            'buyer:id,name,username,avatar_path',
            'seller:id,name,username,avatar_path',
            'opener:id,name,username',
            'assignedAgent:id,name',
            'resolver:id,name',
            'order:id,order_number,gig_title,status',
            'contract:id,contract_number,title,status',
            'milestone:id,title,status',
            'evidence.author:id,name,username',
        ]);

        $isStaff = $viewer->isStaff();
        $evidenceItems = $dispute->evidence
            ->when(! $isStaff, fn ($col) => $col->where('is_internal_note', false))
            ->map(fn (DisputeEvidence $ev) => [
                'id' => $ev->id,
                'author_name' => $ev->author->name,
                'author_role' => $ev->author_role,
                'is_internal_note' => $ev->is_internal_note,
                'body' => $ev->body,
                'attachments' => collect($ev->attachments ?? [])->map(fn (array $f, int $idx) => [
                    'original_name' => $f['original_name'],
                    'size_bytes' => $f['size_bytes'],
                    'download_url' => route('disputes.evidence.download', [
                        'dispute' => $dispute->id,
                        'evidence' => $ev->id,
                        'index' => $idx,
                    ]),
                ])->values()->all(),
                'created_at' => $ev->created_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('disputes/show', [
            'panelContext' => $isStaff
                ? ($viewer->can('admin.access') ? 'admin' : 'support')
                : 'member',
            'dispute' => [
                'id' => $dispute->id,
                'dispute_number' => $dispute->dispute_number,
                'status' => $dispute->status->value,
                'status_label' => $dispute->status->label(),
                'is_terminal' => $dispute->status->isTerminal(),
                'reason_category' => $dispute->reason_category,
                'summary' => $dispute->summary,
                'description' => $dispute->description,
                'escrow_amount_cents' => $dispute->escrow_amount_cents,
                'buyer_refund_cents' => $dispute->buyer_refund_cents,
                'seller_payout_cents' => $dispute->seller_payout_cents,
                'platform_fee_cents' => $dispute->platform_fee_cents,
                'resolution_type' => $dispute->resolution_type?->value,
                'resolution_label' => $dispute->resolution_type?->label(),
                'resolution_note' => $dispute->resolution_note,
                'target_url' => $dispute->order_id !== null
                    ? route($isStaff ? 'support.orders.show' : 'orders.show', $dispute->order_id)
                    : ($dispute->contract_id !== null ? route($isStaff ? 'support.contracts.show' : 'contracts.show', $dispute->contract_id) : null),
                'target_label' => $dispute->order !== null
                    ? "Order {$dispute->order->order_number}: {$dispute->order->gig_title}"
                    : ($dispute->contract !== null
                        ? "Contract {$dispute->contract->contract_number}".($dispute->milestone !== null ? " — {$dispute->milestone->title}" : '')
                        : 'Case'),
                'buyer' => [
                    'id' => $dispute->buyer_id,
                    'name' => $dispute->buyer->name,
                    'username' => $dispute->buyer->username,
                ],
                'seller' => [
                    'id' => $dispute->seller_id,
                    'name' => $dispute->seller->name,
                    'username' => $dispute->seller->username,
                ],
                'opener_name' => $dispute->opener->name,
                'assigned_agent_name' => $dispute->assignedAgent?->name,
                'resolver_name' => $dispute->resolver?->name,
                'resolved_at' => $dispute->resolved_at?->toIso8601String(),
                'created_at' => $dispute->created_at?->toIso8601String(),
                'abilities' => [
                    'can_post_evidence' => Gate::forUser($viewer)->allows('postEvidence', $dispute),
                    'can_mediate' => Gate::forUser($viewer)->allows('mediate', $dispute),
                    'can_resolve' => Gate::forUser($viewer)->allows('resolve', $dispute),
                    'can_withdraw' => Gate::forUser($viewer)->allows('withdraw', $dispute),
                ],
            ],
            'evidence' => $evidenceItems,
        ]);
    }

    public function openForOrder(Request $request, Order $order, OpenDisputeAction $action): RedirectResponse
    {
        $data = $request->validate([
            'reason_category' => ['required', Rule::in(['late_delivery', 'quality_issue', 'scope_mismatch', 'unresponsive', 'other'])],
            'summary' => ['required', 'string', 'min:10', 'max:140'],
            'description' => ['required', 'string', 'min:20', 'max:4000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:20480'],
        ]);

        /** @var array<int, mixed> $rawFiles */
        $rawFiles = is_array($request->file('files', [])) ? $request->file('files', []) : [];
        /** @var array<int, UploadedFile> $files */
        $files = array_values(array_filter($rawFiles, fn (mixed $f): bool => $f instanceof UploadedFile));

        /** @var User $opener */
        $opener = $request->user();

        $dispute = $action->forOrder(
            order: $order,
            opener: $opener,
            reasonCategory: (string) $data['reason_category'],
            summary: (string) $data['summary'],
            description: (string) $data['description'],
            files: $files,
        );

        return redirect()->route('disputes.show', $dispute->id)->with('success', __("Dispute {$dispute->dispute_number} opened. Escrow is safely frozen."));
    }

    public function openForMilestone(
        Request $request,
        Contract $contract,
        ContractMilestone $milestone,
        OpenDisputeAction $action,
    ): RedirectResponse {
        $data = $request->validate([
            'reason_category' => ['required', Rule::in(['late_delivery', 'quality_issue', 'scope_mismatch', 'unresponsive', 'other'])],
            'summary' => ['required', 'string', 'min:10', 'max:140'],
            'description' => ['required', 'string', 'min:20', 'max:4000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:20480'],
        ]);

        /** @var array<int, mixed> $rawFiles */
        $rawFiles = is_array($request->file('files', [])) ? $request->file('files', []) : [];
        /** @var array<int, UploadedFile> $files */
        $files = array_values(array_filter($rawFiles, fn (mixed $f): bool => $f instanceof UploadedFile));

        /** @var User $opener */
        $opener = $request->user();

        $dispute = $action->forMilestone(
            contract: $contract,
            milestone: $milestone,
            opener: $opener,
            reasonCategory: (string) $data['reason_category'],
            summary: (string) $data['summary'],
            description: (string) $data['description'],
            files: $files,
        );

        return redirect()->route('disputes.show', $dispute->id)->with('success', __("Dispute {$dispute->dispute_number} opened on milestone escrow."));
    }

    public function postEvidence(Request $request, Dispute $dispute): RedirectResponse
    {
        Gate::authorize('postEvidence', $dispute);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:5', 'max:4000'],
            'is_internal_note' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:20480'],
        ]);

        /** @var User $author */
        $author = $request->user();

        $isInternal = ! empty($data['is_internal_note']) && Gate::forUser($author)->allows('mediate', $dispute);

        $role = match (true) {
            $author->id === $dispute->buyer_id => 'buyer',
            $author->id === $dispute->seller_id => 'seller',
            $author->can('disputes.resolve') => 'admin',
            default => 'support',
        };

        /** @var array<int, mixed> $rawFiles */
        $rawFiles = is_array($request->file('files', [])) ? $request->file('files', []) : [];
        /** @var array<int, UploadedFile> $files */
        $files = array_values(array_filter($rawFiles, fn (mixed $f): bool => $f instanceof UploadedFile));

        $stored = [];
        foreach ($files as $file) {
            $path = $file->store("disputes/{$dispute->id}", 'local');
            $stored[] = [
                'disk' => 'local',
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                'mime_type' => (string) ($file->getMimeType() ?? 'application/octet-stream'),
                'size_bytes' => (int) $file->getSize(),
            ];
        }

        $dispute->evidence()->create([
            'user_id' => $author->id,
            'author_role' => $role,
            'is_internal_note' => $isInternal,
            'body' => trim((string) $data['body']),
            'attachments' => $stored !== [] ? $stored : null,
        ]);

        if ($author->isStaff() && $dispute->status === DisputeStatus::Open) {
            $dispute->forceFill([
                'status' => DisputeStatus::UnderReview,
                'assigned_agent_id' => $dispute->assigned_agent_id ?? $author->id,
            ])->save();
        }

        if (! $isInternal) {
            foreach ([$dispute->buyer_id, $dispute->seller_id] as $participantId) {
                if ($participantId !== $author->id) {
                    User::query()->find($participantId)?->notify(new MarketplaceAlert(
                        category: 'orders',
                        title: "New Evidence on Dispute {$dispute->dispute_number}",
                        body: "{$author->name} posted an update in your dispute resolution thread.",
                        actionUrl: route('disputes.show', $dispute->id, absolute: false),
                        actionLabel: 'View Case',
                        meta: ['dispute_id' => $dispute->id],
                    ));
                }
            }
        }

        return back()->with('success', $isInternal ? __('Internal mediation note logged.') : __('Evidence response posted.'));
    }

    public function downloadEvidenceFile(Dispute $dispute, DisputeEvidence $evidence, int $index): StreamedResponse
    {
        Gate::authorize('view', $dispute);
        abort_unless($evidence->dispute_id === $dispute->id, 404);

        /** @var User $viewer */
        $viewer = request()->user();
        if ($evidence->is_internal_note && ! $viewer->isStaff()) {
            abort(403);
        }

        $files = $evidence->attachments ?? [];
        $file = $files[$index] ?? null;
        abort_if(! is_array($file) || empty($file['path']), 404);

        $disk = $file['disk'];
        $path = $file['path'];
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, $file['original_name']);
    }

    public function withdraw(Request $request, Dispute $dispute, WithdrawDisputeAction $action): RedirectResponse
    {
        Gate::authorize('withdraw', $dispute);

        /** @var User $actor */
        $actor = $request->user();
        $action->execute($dispute, $actor);

        return back()->with('success', __('Dispute withdrawn and work restored.'));
    }
}
