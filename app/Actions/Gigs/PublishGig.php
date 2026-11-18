<?php

namespace App\Actions\Gigs;

use App\Enums\GigMediaType;
use App\Enums\GigStatus;
use App\Enums\SellerLevel;
use App\Models\Gig;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Ranking\GigRankingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublishGig
{
    public function __construct(
        private readonly GigRankingService $rankingService,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Gig $gig, User $seller): Gig
    {
        if (! $gig->hasAllCreationStepsComplete()) {
            throw ValidationException::withMessages([
                'publish' => __('Please complete all 5 previous wizard steps before publishing.'),
            ]);
        }

        if ($gig->media()->where('type', GigMediaType::Image->value)->count() < 1) {
            throw ValidationException::withMessages([
                'publish' => __('At least one gig image is required before publishing.'),
            ]);
        }

        $checklist = $seller->verificationChecklist();
        if (! $checklist['can_publish']) {
            throw ValidationException::withMessages([
                'publish' => __('Please complete all required identity, phone, email, and tax verifications before publishing.'),
            ]);
        }

        $rules = PlatformSetting::gigPublishRules();
        $isTrustedSeller = $seller->sellerLevel() !== SellerLevel::New;
        $targetStatus = ($rules['auto_approve_trusted_sellers'] && $isTrustedSeller)
            ? GigStatus::Active
            : GigStatus::PendingReview;

        return DB::transaction(function () use ($gig, $targetStatus) {
            $gig->forceFill([
                'status' => $targetStatus,
                'rejection_reason' => null,
                'published_at' => $gig->published_at ?? now(),
                'current_step' => 6,
            ])->save();

            return $this->rankingService->recomputeGig($gig->fresh() ?? $gig);
        });
    }
}
