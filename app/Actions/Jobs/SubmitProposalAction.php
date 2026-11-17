<?php

namespace App\Actions\Jobs;

use App\Enums\JobContractType;
use App\Enums\ProposalStatus;
use App\Models\ProjectJob;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\Jobs\ConnectsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SubmitProposalAction
{
    public function __construct(
        private readonly ConnectsService $connects,
    ) {}

    /**
     * @param  array<int, array{title: string, amount_dollars: int, due_days?: int|null}>  $milestonesInput
     * @param  array<int, UploadedFile>  $files
     */
    public function execute(
        ProjectJob $job,
        User $seller,
        string $coverLetter,
        int $bidAmountCents,
        ?int $estimatedDays = null,
        array $milestonesInput = [],
        array $files = [],
    ): Proposal {
        if (! Gate::forUser($seller)->allows('submitProposal', $job)) {
            throw ValidationException::withMessages([
                'proposal' => __('You are not eligible to submit a proposal for this job.'),
            ]);
        }

        if (Proposal::query()->where('project_job_id', $job->id)->where('seller_id', $seller->id)->exists()) {
            throw ValidationException::withMessages([
                'proposal' => __('You have already submitted a proposal on this job.'),
            ]);
        }

        $proposedMilestones = null;
        if ($job->contract_type === JobContractType::Fixed && $milestonesInput !== []) {
            $proposedMilestones = array_map(fn (array $m) => [
                'title' => trim($m['title']),
                'amount_cents' => $m['amount_dollars'] * 100,
                'due_days' => isset($m['due_days']) ? (int) $m['due_days'] : null,
            ], $milestonesInput);
        }

        $storedFiles = [];
        foreach ($files as $file) {
            $path = $file->store("jobs/{$job->id}/proposals/{$seller->id}", 'local');
            $storedFiles[] = [
                'disk' => 'local',
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                'mime_type' => (string) ($file->getMimeType() ?? 'application/octet-stream'),
                'size_bytes' => (int) $file->getSize(),
            ];
        }

        /** @var Proposal $proposal */
        $proposal = DB::transaction(function () use (
            $job,
            $seller,
            $coverLetter,
            $bidAmountCents,
            $estimatedDays,
            $proposedMilestones,
            $storedFiles,
        ) {
            /** @var ProjectJob $lockedJob */
            $lockedJob = ProjectJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();

            if (! $lockedJob->status->acceptsProposals()) {
                throw ValidationException::withMessages([
                    'proposal' => __('This job is no longer accepting proposals.'),
                ]);
            }

            /** @var Proposal $created */
            $created = Proposal::query()->create([
                'project_job_id' => $lockedJob->id,
                'seller_id' => $seller->id,
                'cover_letter' => trim($coverLetter),
                'bid_amount_cents' => $bidAmountCents,
                'estimated_days' => $estimatedDays,
                'proposed_milestones' => $proposedMilestones,
                'attachments' => $storedFiles !== [] ? $storedFiles : null,
                'connects_spent' => $lockedJob->connects_cost,
                'status' => ProposalStatus::Submitted,
            ]);

            $this->connects->debit(
                user: $seller,
                amount: $lockedJob->connects_cost,
                type: 'proposal_spend',
                description: "Proposal submitted on: {$lockedJob->title}",
                refType: Proposal::class,
                refId: $created->id,
            );

            $lockedJob->increment('proposals_count');

            return $created;
        });

        $buyer = User::query()->find($job->buyer_id);
        $buyer?->notify(new MarketplaceAlert(
            category: 'offers',
            title: "New Proposal on \"{$job->title}\"",
            body: "{$seller->name} submitted a proposal. Review cover letter and milestones in My Jobs.",
            actionUrl: route('jobs.mine.show', $job, absolute: false),
            actionLabel: 'Review Proposals',
            meta: ['project_job_id' => $job->id, 'proposal_id' => $proposal->id],
        ));

        return $proposal;
    }
}
