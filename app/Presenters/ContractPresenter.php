<?php

namespace App\Presenters;

use App\Enums\ContractStatus;
use App\Enums\JobContractType;
use App\Enums\MilestoneStatus;
use App\Enums\TimesheetStatus;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\ContractTimesheet;
use App\Models\Dispute;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ContractPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Contract $contract, User $viewer): array
    {
        $isBuyer = $contract->buyer_id === $viewer->id;
        $counterparty = $isBuyer ? $contract->seller : $contract->buyer;

        return [
            'id' => $contract->id,
            'contract_number' => $contract->contract_number,
            'title' => $contract->title,
            'contract_type' => $contract->contract_type->value,
            'contract_type_label' => $contract->contract_type->label(),
            'status' => $contract->status->value,
            'status_label' => $contract->status->label(),
            'agreed_amount_cents' => $contract->agreed_amount_cents,
            'weekly_hour_limit' => $contract->weekly_hour_limit,
            'is_buyer' => $isBuyer,
            'counterparty' => [
                'id' => $counterparty->id,
                'name' => $counterparty->name,
                'username' => $counterparty->username,
                'avatar' => $counterparty->avatar,
            ],
            'milestones_count' => $contract->milestones->count(),
            'approved_milestones_count' => $contract->milestones->where('status', MilestoneStatus::Approved)->count(),
            'started_at' => $contract->started_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function workspace(Contract $contract, User $viewer): array
    {
        $isBuyer = $contract->buyer_id === $viewer->id;
        $isSeller = $contract->seller_id === $viewer->id;
        $isActive = $contract->status === ContractStatus::Active;

        /** @var Dispute|null $dispute */
        $dispute = $contract->dispute;

        $fundedEscrowCents = (int) $contract->milestones
            ->whereIn('status', [MilestoneStatus::Funded, MilestoneStatus::Submitted, MilestoneStatus::RevisionRequested])
            ->sum('amount_cents');

        $releasedTotalCents = (int) $contract->milestones
            ->where('status', MilestoneStatus::Approved)
            ->sum('amount_cents')
            + (int) $contract->timesheets
                ->where('status', TimesheetStatus::Paid)
                ->sum('subtotal_cents');

        $hasPendingEscrow = $contract->milestones
            ->whereIn('status', [MilestoneStatus::Funded, MilestoneStatus::Submitted, MilestoneStatus::RevisionRequested])
            ->isNotEmpty()
            || $contract->timesheets->where('status', TimesheetStatus::Submitted)->isNotEmpty();

        return [
            'id' => $contract->id,
            'contract_number' => $contract->contract_number,
            'title' => $contract->title,
            'description' => $contract->description,
            'contract_type' => $contract->contract_type->value,
            'contract_type_label' => $contract->contract_type->label(),
            'agreed_amount_cents' => $contract->agreed_amount_cents,
            'weekly_hour_limit' => $contract->weekly_hour_limit,
            'status' => $contract->status->value,
            'status_label' => $contract->status->label(),
            'role' => $isBuyer ? 'buyer' : ($isSeller ? 'seller' : 'staff'),
            'buyer' => [
                'id' => $contract->buyer_id,
                'name' => $contract->buyer->name,
                'username' => $contract->buyer->username,
                'avatar' => $contract->buyer->avatar,
            ],
            'seller' => [
                'id' => $contract->seller_id,
                'name' => $contract->seller->name,
                'username' => $contract->seller->username,
                'avatar' => $contract->seller->avatar,
            ],
            'totals' => [
                'escrow_held_cents' => $fundedEscrowCents,
                'released_cents' => $releasedTotalCents,
            ],
            'milestones' => $contract->milestones->map(fn (ContractMilestone $m) => [
                'id' => $m->id,
                'title' => $m->title,
                'description' => $m->description,
                'amount_cents' => $m->amount_cents,
                'total_cents' => $m->total_cents,
                'seller_net_cents' => $m->seller_net_cents,
                'due_date' => $m->due_date?->toDateString(),
                'status' => $m->status->value,
                'status_label' => $m->status->label(),
                'submission_note' => $m->submission_note,
                'revision_note' => $m->revision_note,
                'submissions' => collect($m->submissions ?? [])->map(fn (array $f, int $idx) => [
                    'original_name' => $f['original_name'],
                    'size_bytes' => $f['size_bytes'],
                    'download_url' => route($viewer->isStaff() ? 'support.contracts.milestones.download' : 'contracts.milestones.download', [
                        'contract' => $contract->id,
                        'milestone' => $m->id,
                        'index' => $idx,
                    ]),
                ])->values()->all(),
                'can_fund' => $isBuyer && $isActive && $m->status === MilestoneStatus::Draft,
                'can_submit' => $isSeller && $isActive && in_array($m->status, [MilestoneStatus::Funded, MilestoneStatus::RevisionRequested], true),
                'can_approve' => $isBuyer && $isActive && $m->status === MilestoneStatus::Submitted,
                'can_request_revision' => $isBuyer && $isActive && $m->status === MilestoneStatus::Submitted,
                'can_refund' => $isBuyer && $isActive && in_array($m->status, [MilestoneStatus::Funded, MilestoneStatus::RevisionRequested, MilestoneStatus::Submitted], true),
                'can_dispute' => ($isBuyer || $isSeller)
                    && $isActive
                    && $dispute === null
                    && in_array($m->status, [MilestoneStatus::Funded, MilestoneStatus::RevisionRequested, MilestoneStatus::Submitted], true),
            ])->values()->all(),
            'timesheets' => $contract->timesheets->map(fn (ContractTimesheet $ts) => [
                'id' => $ts->id,
                'week_start' => $ts->week_start->toDateString(),
                'week_end' => $ts->week_end->toDateString(),
                'entries' => $ts->entries,
                'total_minutes' => $ts->total_minutes,
                'hourly_rate_cents' => $ts->hourly_rate_cents,
                'subtotal_cents' => $ts->subtotal_cents,
                'total_cents' => $ts->total_cents,
                'seller_net_cents' => $ts->seller_net_cents,
                'status' => $ts->status->value,
                'status_label' => $ts->status->label(),
                'review_note' => $ts->review_note,
                'can_approve_pay' => $isBuyer && $isActive && $ts->status === TimesheetStatus::Submitted,
            ])->values()->all(),
            'dispute' => $dispute !== null ? [
                'id' => $dispute->id,
                'dispute_number' => $dispute->dispute_number,
                'status' => $dispute->status->value,
                'status_label' => $dispute->status->label(),
            ] : null,
            'reviews' => $contract->reviews->map(fn (Review $r) => [
                'id' => $r->id,
                'reviewer_id' => $r->reviewer_id,
                'reviewer_name' => $r->reviewer->name,
                'reviewer_role' => $r->reviewer_role,
                'overall_rating' => $r->overall_rating,
                'rating_communication' => $r->rating_communication,
                'rating_quality' => $r->rating_quality,
                'rating_value' => $r->rating_value,
                'comment' => $r->comment,
                'reply' => $r->reply,
                'can_reply' => Gate::forUser($viewer)->allows('reply', $r),
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values()->all(),
            'abilities' => [
                'can_add_milestone' => $isBuyer && $isActive && $contract->contract_type === JobContractType::Fixed,
                'can_log_timesheet' => $isSeller && $isActive && $contract->contract_type === JobContractType::Hourly,
                'can_end_contract' => ($isBuyer || $isSeller) && $isActive && ! $hasPendingEscrow,
                'can_review' => in_array($contract->status, [ContractStatus::Completed, ContractStatus::Ended], true)
                    && ($isBuyer || $isSeller)
                    && ! $contract->reviews->contains('reviewer_id', $viewer->id),
            ],
        ];
    }
}
