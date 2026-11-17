<?php

namespace App\Actions\Jobs;

use App\Enums\ContractStatus;
use App\Enums\JobContractType;
use App\Enums\JobStatus;
use App\Enums\MilestoneStatus;
use App\Enums\ProposalStatus;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\ProjectJob;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HireProposalAction
{
    /**
     * @param  array<int, array{title: string, amount_dollars: int, due_date?: string|null}>  $customMilestones
     */
    public function execute(
        Proposal $proposal,
        User $buyer,
        ?int $weeklyHourLimit = null,
        array $customMilestones = [],
    ): Contract {
        /** @var Contract $contract */
        $contract = DB::transaction(function () use ($proposal, $buyer, $weeklyHourLimit, $customMilestones) {
            /** @var Proposal $lockedProposal */
            $lockedProposal = Proposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();

            /** @var ProjectJob $lockedJob */
            $lockedJob = ProjectJob::query()->whereKey($lockedProposal->project_job_id)->lockForUpdate()->firstOrFail();

            if ($lockedJob->buyer_id !== $buyer->id) {
                throw ValidationException::withMessages(['proposal' => __('Unauthorized to hire for this job.')]);
            }

            if (in_array($lockedProposal->status, [ProposalStatus::Hired, ProposalStatus::Withdrawn, ProposalStatus::Declined], true)) {
                throw ValidationException::withMessages(['proposal' => __('This proposal cannot be hired in its current state.')]);
            }

            $now = CarbonImmutable::now();

            /** @var Contract $createdContract */
            $createdContract = Contract::query()->create([
                'contract_number' => Contract::generateContractNumber(),
                'project_job_id' => $lockedJob->id,
                'proposal_id' => $lockedProposal->id,
                'buyer_id' => $buyer->id,
                'seller_id' => $lockedProposal->seller_id,
                'title' => $lockedJob->title,
                'description' => $lockedJob->description,
                'contract_type' => $lockedJob->contract_type,
                'agreed_amount_cents' => $lockedProposal->bid_amount_cents,
                'weekly_hour_limit' => $lockedJob->contract_type === JobContractType::Hourly ? ($weeklyHourLimit ?? 40) : null,
                'status' => ContractStatus::Active,
                'started_at' => $now,
            ]);

            if ($lockedJob->contract_type === JobContractType::Fixed) {
                $milestonesToCreate = [];

                if ($customMilestones !== []) {
                    foreach ($customMilestones as $idx => $m) {
                        $milestonesToCreate[] = [
                            'title' => trim($m['title']),
                            'amount_cents' => $m['amount_dollars'] * 100,
                            'sort_order' => $idx,
                            'due_date' => $m['due_date'] ?? null,
                        ];
                    }
                } elseif (is_array($lockedProposal->proposed_milestones) && $lockedProposal->proposed_milestones !== []) {
                    foreach ($lockedProposal->proposed_milestones as $idx => $m) {
                        $milestonesToCreate[] = [
                            'title' => trim((string) $m['title']),
                            'amount_cents' => (int) $m['amount_cents'],
                            'sort_order' => $idx,
                            'due_date' => ! empty($m['due_days']) ? $now->addDays((int) $m['due_days'])->toDateString() : null,
                        ];
                    }
                } else {
                    $milestonesToCreate[] = [
                        'title' => 'Full Project Delivery Milestone',
                        'amount_cents' => $lockedProposal->bid_amount_cents,
                        'sort_order' => 0,
                        'due_date' => $lockedProposal->estimated_days ? $now->addDays($lockedProposal->estimated_days)->toDateString() : null,
                    ];
                }

                foreach ($milestonesToCreate as $item) {
                    ContractMilestone::query()->create([
                        'contract_id' => $createdContract->id,
                        'title' => $item['title'],
                        'amount_cents' => $item['amount_cents'],
                        'sort_order' => $item['sort_order'],
                        'due_date' => $item['due_date'],
                        'status' => MilestoneStatus::Draft,
                    ]);
                }
            }

            $lockedProposal->forceFill([
                'status' => ProposalStatus::Hired,
                'hired_at' => $now,
            ])->save();

            $lockedJob->forceFill([
                'status' => JobStatus::Hired,
                'closed_at' => $now,
            ])->save();

            return $createdContract;
        });

        $seller = User::query()->find($contract->seller_id);
        $seller?->notify(new MarketplaceAlert(
            category: 'offers',
            title: "You Were Hired! ({$contract->contract_number})",
            body: "{$buyer->name} hired your proposal for \"{$contract->title}\". Open your Contract Workspace to begin.",
            actionUrl: route('contracts.show', $contract, absolute: false),
            actionLabel: 'Open Contract',
            meta: ['contract_id' => $contract->id],
        ));

        return $contract;
    }
}
