<?php

namespace App\Actions\Gigs;

use App\Enums\GigStatus;
use App\Models\Gig;
use App\Models\User;
use App\Services\Ranking\GigRankingService;
use Illuminate\Validation\ValidationException;

class ModerateGig
{
    public function __construct(
        private readonly GigRankingService $rankingService,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Gig $gig, User $moderator, GigStatus $decision, ?string $reason = null): Gig
    {
        $allowed = [GigStatus::Active, GigStatus::RequiresModification, GigStatus::Rejected];
        if (! in_array($decision, $allowed, true)) {
            throw ValidationException::withMessages(['status' => __('Invalid moderation decision.')]);
        }

        if ($decision !== GigStatus::Active && blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('Please provide feedback when rejecting or requesting changes.')]);
        }

        $gig->forceFill([
            'status' => $decision,
            'rejection_reason' => $decision === GigStatus::Active ? null : trim((string) $reason),
            'reviewed_by' => $moderator->id,
            'reviewed_at' => now(),
            'published_at' => $decision === GigStatus::Active ? ($gig->published_at ?? now()) : $gig->published_at,
        ])->save();

        return $this->rankingService->recomputeGig($gig);
    }
}
