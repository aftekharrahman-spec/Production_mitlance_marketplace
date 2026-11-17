<?php

namespace App\Presenters;

use App\Enums\JobVisibility;
use App\Models\Contract;
use App\Models\ProjectJob;
use App\Models\Proposal;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class JobPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function card(ProjectJob $job): array
    {
        return [
            'id' => $job->id,
            'title' => $job->title,
            'slug' => $job->slug,
            'excerpt' => Str::limit(trim(strip_tags($job->description)), 180),
            'contract_type' => $job->contract_type->value,
            'contract_type_label' => $job->contract_type->label(),
            'budget_min_cents' => $job->budget_min_cents,
            'budget_max_cents' => $job->budget_max_cents,
            'duration_label' => $job->estimated_duration->label(),
            'experience_label' => $job->experience_level->label(),
            'visibility' => $job->visibility->value,
            'visibility_label' => $job->visibility->label(),
            'connects_cost' => $job->connects_cost,
            'proposals_count' => $job->proposals_count,
            'status' => $job->status->value,
            'status_label' => $job->status->label(),
            'category' => $job->category->only(['id', 'name', 'slug']),
            'subcategory' => $job->subcategory?->only(['id', 'name', 'slug']),
            'skills' => $job->skills->map(fn (Skill $s) => ['id' => $s->id, 'name' => $s->name, 'slug' => $s->slug])->values()->all(),
            'buyer' => [
                'name' => $job->buyer->name,
                'username' => $job->buyer->username,
                'country_code' => $job->buyer->country_code,
            ],
            'published_at' => $job->published_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(ProjectJob $job, ?User $viewer, ?Proposal $viewerProposal = null): array
    {
        return [
            ...self::card($job),
            'description' => $job->description,
            'attachments' => collect($job->attachments ?? [])->map(fn (array $f, int $idx) => [
                'original_name' => $f['original_name'],
                'size_bytes' => $f['size_bytes'],
                'download_url' => route('jobs.attachments.download', ['projectJob' => $job->slug, 'index' => $idx]),
            ])->values()->all(),
            'is_owner' => $viewer !== null && $job->buyer_id === $viewer->id,
            'can_submit_proposal' => $viewer !== null
                && $viewerProposal === null
                && Gate::forUser($viewer)->allows('submitProposal', $job),
            'viewer_connects_balance' => $viewer !== null ? $viewer->connects_balance : 0,
            'viewer_proposal' => $viewerProposal !== null ? self::proposalSummary($viewerProposal) : null,
            'invite_only_badge' => $job->visibility === JobVisibility::InviteOnly,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function proposalSummary(Proposal $proposal): array
    {
        /** @var Contract|null $contract */
        $contract = $proposal->contract;

        return [
            'id' => $proposal->id,
            'cover_letter' => $proposal->cover_letter,
            'bid_amount_cents' => $proposal->bid_amount_cents,
            'estimated_days' => $proposal->estimated_days,
            'proposed_milestones' => $proposal->proposed_milestones ?? [],
            'connects_spent' => $proposal->connects_spent,
            'status' => $proposal->status->value,
            'status_label' => $proposal->status->label(),
            'buyer_note' => $proposal->buyer_note,
            'contract_id' => $contract?->id,
            'attachments' => collect($proposal->attachments ?? [])->map(fn (array $f, int $idx) => [
                'original_name' => $f['original_name'],
                'size_bytes' => $f['size_bytes'],
                'download_url' => route('proposals.attachments.download', ['proposal' => $proposal->id, 'index' => $idx]),
            ])->values()->all(),
            'created_at' => $proposal->created_at?->toIso8601String(),
        ];
    }
}
