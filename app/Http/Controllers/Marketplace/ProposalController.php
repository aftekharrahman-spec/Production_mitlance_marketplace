<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Jobs\HireProposalAction;
use App\Actions\Jobs\SubmitProposalAction;
use App\Enums\ProposalStatus;
use App\Http\Controllers\Controller;
use App\Models\ProjectJob;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Presenters\JobPresenter;
use App\Rules\NoContactInfo;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProposalController extends Controller
{
    public function sellerIndex(Request $request): Response
    {
        /** @var User $seller */
        $seller = $request->user();

        $proposals = $seller->proposals()
            ->with(['job.category:id,name,slug', 'contract:id,proposal_id,contract_number,status'])
            ->latest('id')
            ->paginate(12);

        return Inertia::render('seller/proposals', [
            'connectsBalance' => $seller->connects_balance,
            'proposals' => collect($proposals->items())->map(fn (Proposal $p) => [
                ...JobPresenter::proposalSummary($p),
                'job' => [
                    'id' => $p->job->id,
                    'title' => $p->job->title,
                    'slug' => $p->job->slug,
                    'contract_type' => $p->job->contract_type->value,
                    'status' => $p->job->status->value,
                    'status_label' => $p->job->status->label(),
                    'category_name' => $p->job->category->name,
                ],
                'contract_number' => $p->contract?->contract_number,
            ])->values(),
            'pagination' => [
                'current_page' => $proposals->currentPage(),
                'last_page' => $proposals->lastPage(),
                'total' => $proposals->total(),
                'prev_url' => $proposals->previousPageUrl(),
                'next_url' => $proposals->nextPageUrl(),
            ],
        ]);
    }

    public function store(
        Request $request,
        ProjectJob $projectJob,
        SubmitProposalAction $action,
    ): RedirectResponse {
        $data = $request->validate([
            'cover_letter' => ['required', 'string', 'min:30', 'max:4000', new NoContactInfo],
            'bid_dollars' => ['required', 'integer', 'min:5', 'max:200000'],
            'estimated_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'milestones' => ['nullable', 'array', 'max:10'],
            'milestones.*.title' => ['required_with:milestones', 'string', 'min:3', 'max:120'],
            'milestones.*.amount_dollars' => ['required_with:milestones', 'integer', 'min:5', 'max:200000'],
            'milestones.*.due_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:20480'],
        ]);

        /** @var array<int, mixed> $rawFiles */
        $rawFiles = is_array($request->file('attachments', [])) ? $request->file('attachments', []) : [];
        /** @var array<int, UploadedFile> $files */
        $files = array_values(array_filter($rawFiles, fn (mixed $f): bool => $f instanceof UploadedFile));

        /** @var User $seller */
        $seller = $request->user();

        /** @var array<int, array{title: string, amount_dollars: int, due_days?: int|null}> $milestones */
        $milestones = is_array($data['milestones'] ?? null) ? $data['milestones'] : [];

        $action->execute(
            job: $projectJob,
            seller: $seller,
            coverLetter: (string) $data['cover_letter'],
            bidAmountCents: (int) $data['bid_dollars'] * 100,
            estimatedDays: isset($data['estimated_days']) ? (int) $data['estimated_days'] : null,
            milestonesInput: $milestones,
            files: $files,
        );

        return redirect()->route('seller.proposals.index')->with('success', __('Proposal submitted successfully!'));
    }

    public function withdraw(Request $request, Proposal $proposal): RedirectResponse
    {
        Gate::authorize('withdraw', $proposal);

        if (! in_array($proposal->status, [ProposalStatus::Submitted, ProposalStatus::Shortlisted, ProposalStatus::Interviewing], true)) {
            return back()->with('error', __('This proposal can no longer be withdrawn.'));
        }

        $proposal->forceFill([
            'status' => ProposalStatus::Withdrawn,
            'withdrawn_at' => CarbonImmutable::now(),
        ])->save();

        return back()->with('success', __('Proposal withdrawn.'));
    }

    public function updateStatus(Request $request, Proposal $proposal): RedirectResponse
    {
        Gate::authorize('manageByBuyer', $proposal);

        $data = $request->validate([
            'status' => ['required', Rule::in(['shortlisted', 'interviewing', 'declined'])],
            'buyer_note' => ['nullable', 'string', 'max:500'],
        ]);

        $status = ProposalStatus::from((string) $data['status']);

        $proposal->forceFill([
            'status' => $status,
            'buyer_note' => isset($data['buyer_note']) ? trim((string) $data['buyer_note']) : $proposal->buyer_note,
            'shortlisted_at' => $status === ProposalStatus::Shortlisted ? CarbonImmutable::now() : $proposal->shortlisted_at,
        ])->save();

        if (in_array($status, [ProposalStatus::Shortlisted, ProposalStatus::Interviewing], true)) {
            $seller = User::query()->find($proposal->seller_id);
            $seller?->notify(new MarketplaceAlert(
                category: 'offers',
                title: "Proposal {$status->label()}",
                body: "Your proposal on \"{$proposal->job->title}\" is now {$status->label()}.",
                actionUrl: route('jobs.show', $proposal->job, absolute: false),
                actionLabel: 'View Job',
                meta: ['proposal_id' => $proposal->id],
            ));
        }

        return back()->with('success', __("Proposal marked as {$status->label()}."));
    }

    public function hire(
        Request $request,
        Proposal $proposal,
        HireProposalAction $action,
    ): RedirectResponse {
        Gate::authorize('manageByBuyer', $proposal);

        $data = $request->validate([
            'weekly_hour_limit' => ['nullable', 'integer', 'min:1', 'max:80'],
            'milestones' => ['nullable', 'array', 'max:10'],
            'milestones.*.title' => ['required_with:milestones', 'string', 'min:3', 'max:120'],
            'milestones.*.amount_dollars' => ['required_with:milestones', 'integer', 'min:5', 'max:200000'],
            'milestones.*.due_date' => ['nullable', 'date'],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();
        /** @var array<int, array{title: string, amount_dollars: int, due_date?: string|null}> $milestones */
        $milestones = is_array($data['milestones'] ?? null) ? $data['milestones'] : [];

        $contract = $action->execute(
            proposal: $proposal,
            buyer: $buyer,
            weeklyHourLimit: isset($data['weekly_hour_limit']) ? (int) $data['weekly_hour_limit'] : null,
            customMilestones: $milestones,
        );

        return redirect()->route('contracts.show', $contract)->with('success', __("Contract {$contract->contract_number} started!"));
    }
}
