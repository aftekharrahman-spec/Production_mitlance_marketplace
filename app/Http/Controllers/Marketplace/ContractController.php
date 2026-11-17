<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Contracts\ApproveMilestoneAction;
use App\Actions\Contracts\ApproveTimesheetPaymentAction;
use App\Actions\Contracts\FundMilestoneAction;
use App\Actions\Contracts\RefundMilestoneAction;
use App\Enums\ContractStatus;
use App\Enums\JobContractType;
use App\Enums\MilestoneStatus;
use App\Enums\TimesheetStatus;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\ContractTimesheet;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Presenters\ContractPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $roleFilter = $request->string('role', 'all')->toString();

        $contracts = Contract::query()
            ->when($roleFilter === 'buying', fn ($q) => $q->where('buyer_id', $user->id))
            ->when($roleFilter === 'selling', fn ($q) => $q->where('seller_id', $user->id))
            ->when(! in_array($roleFilter, ['buying', 'selling'], true), fn ($q) => $q->where(fn ($sq) => $sq->where('buyer_id', $user->id)->orWhere('seller_id', $user->id)))
            ->with(['buyer:id,name,username,avatar_path', 'seller:id,name,username,avatar_path', 'milestones:id,contract_id,status'])
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('contracts/index', [
            'roleFilter' => $roleFilter,
            'contracts' => collect($contracts->items())->map(fn (Contract $c) => ContractPresenter::summary($c, $user))->values(),
            'pagination' => [
                'current_page' => $contracts->currentPage(),
                'last_page' => $contracts->lastPage(),
                'total' => $contracts->total(),
                'prev_url' => $contracts->previousPageUrl(),
                'next_url' => $contracts->nextPageUrl(),
            ],
        ]);
    }

    public function show(Request $request, Contract $contract): Response
    {
        Gate::authorize('view', $contract);

        /** @var User $viewer */
        $viewer = $request->user();

        $contract->load([
            'buyer:id,name,username,avatar_path',
            'seller:id,name,username,avatar_path',
            'milestones',
            'timesheets',
            'reviews.reviewer:id,name,username,avatar_path',
            'dispute',
        ]);

        return Inertia::render('contracts/show', [
            'contract' => ContractPresenter::workspace($contract, $viewer),
        ]);
    }

    public function addMilestone(Request $request, Contract $contract): RedirectResponse
    {
        Gate::authorize('actAsBuyer', $contract);

        if ($contract->status !== ContractStatus::Active || $contract->contract_type !== JobContractType::Fixed) {
            return back()->with('error', __('Milestones can only be added to active fixed-price contracts.'));
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'amount_dollars' => ['required', 'integer', 'min:5', 'max:200000'],
            'due_date' => ['nullable', 'date'],
        ]);

        $nextOrder = ((int) $contract->milestones()->max('sort_order')) + 1;

        $contract->milestones()->create([
            'title' => trim((string) $data['title']),
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'amount_cents' => (int) $data['amount_dollars'] * 100,
            'sort_order' => $nextOrder,
            'due_date' => $data['due_date'] ?? null,
            'status' => MilestoneStatus::Draft,
        ]);

        return back()->with('success', __('Milestone added to contract.'));
    }

    public function fundMilestone(
        Request $request,
        Contract $contract,
        ContractMilestone $milestone,
        FundMilestoneAction $action,
    ): RedirectResponse {
        Gate::authorize('actAsBuyer', $contract);
        abort_unless($milestone->contract_id === $contract->id, 404);

        /** @var User $buyer */
        $buyer = $request->user();
        $action->execute($contract, $milestone, $buyer);

        return back()->with('success', __('Milestone funded into escrow!'));
    }

    public function submitMilestone(
        Request $request,
        Contract $contract,
        ContractMilestone $milestone,
    ): RedirectResponse {
        Gate::authorize('actAsSeller', $contract);
        abort_unless($milestone->contract_id === $contract->id, 404);

        if (! in_array($milestone->status, [MilestoneStatus::Funded, MilestoneStatus::RevisionRequested], true)) {
            return back()->with('error', __('This milestone must be funded before submitting deliverables.'));
        }

        $data = $request->validate([
            'submission_note' => ['required', 'string', 'min:15', 'max:3000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:25600'],
        ]);

        /** @var array<int, mixed> $rawFiles */
        $rawFiles = is_array($request->file('files', [])) ? $request->file('files', []) : [];
        /** @var array<int, UploadedFile> $files */
        $files = array_values(array_filter($rawFiles, fn (mixed $f): bool => $f instanceof UploadedFile));

        $stored = [];
        foreach ($files as $file) {
            $path = $file->store("contracts/{$contract->id}/milestones/{$milestone->id}", 'local');
            $stored[] = [
                'disk' => 'local',
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                'mime_type' => (string) ($file->getMimeType() ?? 'application/octet-stream'),
                'size_bytes' => (int) $file->getSize(),
            ];
        }

        $milestone->forceFill([
            'submission_note' => trim((string) $data['submission_note']),
            'submissions' => $stored !== [] ? $stored : $milestone->submissions,
            'status' => MilestoneStatus::Submitted,
            'submitted_at' => CarbonImmutable::now(),
        ])->save();

        $buyer = User::query()->find($contract->buyer_id);
        $buyer?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Milestone Deliverable Submitted ({$contract->contract_number})",
            body: "Work was submitted for milestone \"{$milestone->title}\". Review and approve to release escrow.",
            actionUrl: route('contracts.show', $contract, absolute: false),
            actionLabel: 'Review Milestone',
            meta: ['contract_id' => $contract->id, 'milestone_id' => $milestone->id],
        ));

        return back()->with('success', __('Milestone deliverables submitted for buyer approval.'));
    }

    public function requestMilestoneRevision(
        Request $request,
        Contract $contract,
        ContractMilestone $milestone,
    ): RedirectResponse {
        Gate::authorize('actAsBuyer', $contract);
        abort_unless($milestone->contract_id === $contract->id, 404);

        if ($milestone->status !== MilestoneStatus::Submitted) {
            return back()->with('error', __('Revisions can only be requested on submitted milestones.'));
        }

        $data = $request->validate([
            'revision_note' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $milestone->forceFill([
            'status' => MilestoneStatus::RevisionRequested,
            'revision_note' => trim((string) $data['revision_note']),
        ])->save();

        $seller = User::query()->find($contract->seller_id);
        $seller?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Milestone Changes Requested ({$contract->contract_number})",
            body: "Buyer requested changes on milestone \"{$milestone->title}\".",
            actionUrl: route('contracts.show', $contract, absolute: false),
            actionLabel: 'View Revision Note',
            meta: ['contract_id' => $contract->id, 'milestone_id' => $milestone->id],
        ));

        return back()->with('success', __('Revision request sent to seller.'));
    }

    public function approveMilestone(
        Request $request,
        Contract $contract,
        ContractMilestone $milestone,
        ApproveMilestoneAction $action,
    ): RedirectResponse {
        Gate::authorize('actAsBuyer', $contract);
        abort_unless($milestone->contract_id === $contract->id, 404);

        /** @var User $buyer */
        $buyer = $request->user();
        $action->execute($contract, $milestone, $buyer);

        return back()->with('success', __('Milestone approved and escrow released!'));
    }

    public function refundMilestone(
        Request $request,
        Contract $contract,
        ContractMilestone $milestone,
        RefundMilestoneAction $action,
    ): RedirectResponse {
        Gate::authorize('actAsBuyer', $contract);
        abort_unless($milestone->contract_id === $contract->id, 404);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();
        $action->execute($contract, $milestone, $buyer, (string) $data['reason']);

        return back()->with('success', __('Milestone escrow refunded.'));
    }

    public function downloadMilestoneFile(Contract $contract, ContractMilestone $milestone, int $index): StreamedResponse
    {
        Gate::authorize('view', $contract);
        abort_unless($milestone->contract_id === $contract->id, 404);

        $files = $milestone->submissions ?? [];
        $file = $files[$index] ?? null;
        abort_if(! is_array($file) || empty($file['path']), 404);

        $disk = $file['disk'];
        $path = $file['path'];
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, $file['original_name']);
    }

    public function submitTimesheet(Request $request, Contract $contract): RedirectResponse
    {
        Gate::authorize('actAsSeller', $contract);

        if ($contract->status !== ContractStatus::Active || $contract->contract_type !== JobContractType::Hourly) {
            return back()->with('error', __('Timesheets are only allowed on active hourly contracts.'));
        }

        $data = $request->validate([
            'week_start' => ['required', 'date'],
            'entries' => ['required', 'array', 'min:1', 'max:7'],
            'entries.*.date' => ['required', 'date'],
            'entries.*.minutes' => ['required', 'integer', 'min:15', 'max:1440'],
            'entries.*.memo' => ['required', 'string', 'min:5', 'max:200'],
        ]);

        $weekStart = CarbonImmutable::parse((string) $data['week_start'])->startOfDay();
        $weekEnd = $weekStart->addDays(6);

        if ($contract->timesheets()->whereDate('week_start', $weekStart->toDateString())->exists()) {
            return back()->withErrors(['week_start' => __('A timesheet has already been submitted for that week.')]);
        }

        $totalMinutes = 0;
        $entries = [];
        foreach ($data['entries'] as $entry) {
            $mins = (int) $entry['minutes'];
            $totalMinutes += $mins;
            $entries[] = [
                'date' => (string) $entry['date'],
                'minutes' => $mins,
                'memo' => trim((string) $entry['memo']),
            ];
        }

        if ($contract->weekly_hour_limit !== null && $totalMinutes > $contract->weekly_hour_limit * 60) {
            return back()->withErrors([
                'entries' => __("Weekly logged time cannot exceed {$contract->weekly_hour_limit} hours."),
            ]);
        }

        $subtotalCents = (int) round(($totalMinutes * $contract->agreed_amount_cents) / 60);

        /** @var User $seller */
        $seller = $request->user();

        /** @var ContractTimesheet $timesheet */
        $timesheet = $contract->timesheets()->create([
            'seller_id' => $seller->id,
            'week_start' => $weekStart->toDateString(),
            'week_end' => $weekEnd->toDateString(),
            'entries' => $entries,
            'total_minutes' => $totalMinutes,
            'hourly_rate_cents' => $contract->agreed_amount_cents,
            'subtotal_cents' => $subtotalCents,
            'status' => TimesheetStatus::Submitted,
            'submitted_at' => CarbonImmutable::now(),
        ]);

        $buyer = User::query()->find($contract->buyer_id);
        $buyer?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Weekly Timesheet Submitted ({$contract->contract_number})",
            body: "{$seller->name} logged ".number_format($totalMinutes / 60, 2).' hrs for buyer approval.',
            actionUrl: route('contracts.show', $contract, absolute: false),
            actionLabel: 'Review Timesheet',
            meta: ['contract_id' => $contract->id, 'timesheet_id' => $timesheet->id],
        ));

        return back()->with('success', __('Weekly timesheet submitted for buyer approval.'));
    }

    public function approveTimesheet(
        Request $request,
        Contract $contract,
        ContractTimesheet $timesheet,
        ApproveTimesheetPaymentAction $action,
    ): RedirectResponse {
        Gate::authorize('actAsBuyer', $contract);
        abort_unless($timesheet->contract_id === $contract->id, 404);

        $data = $request->validate([
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();
        $action->execute($contract, $timesheet, $buyer, $data['review_note'] ?? null);

        return back()->with('success', __('Timesheet approved and settled through Escrow Ledger!'));
    }

    public function endContract(Request $request, Contract $contract): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($contract->buyer_id === $user->id || $contract->seller_id === $user->id, 403);

        if ($contract->status !== ContractStatus::Active) {
            return back()->with('error', __('Only active contracts can be ended.'));
        }

        $hasOpenEscrow = $contract->milestones()
            ->whereIn('status', [MilestoneStatus::Funded->value, MilestoneStatus::Submitted->value, MilestoneStatus::RevisionRequested->value])
            ->exists()
            || $contract->timesheets()->where('status', TimesheetStatus::Submitted->value)->exists();

        if ($hasOpenEscrow) {
            return back()->with('error', __('Approve or refund all funded milestones and pending timesheets before ending this contract.'));
        }

        $contract->forceFill([
            'status' => ContractStatus::Ended,
            'ended_at' => CarbonImmutable::now(),
        ])->save();

        return back()->with('success', __('Contract ended cleanly.'));
    }
}
