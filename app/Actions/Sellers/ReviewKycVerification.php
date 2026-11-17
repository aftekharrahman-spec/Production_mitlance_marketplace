<?php

namespace App\Actions\Sellers;

use App\Enums\KycStatus;
use App\Models\KycVerification;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ReviewKycVerification
{
    /**
     * @throws ValidationException
     */
    public function handle(KycVerification $kyc, User $reviewer, KycStatus $decision, ?string $reason = null): KycVerification
    {
        if (! in_array($decision, [KycStatus::Approved, KycStatus::Rejected], true)) {
            throw ValidationException::withMessages(['status' => __('Decision must be approved or rejected.')]);
        }

        if ($decision === KycStatus::Rejected && blank($reason)) {
            throw ValidationException::withMessages(['rejection_reason' => __('Please provide a rejection reason.')]);
        }

        $kyc->forceFill([
            'status' => $decision,
            'rejection_reason' => $decision === KycStatus::Rejected ? trim((string) $reason) : null,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ])->save();

        return $kyc;
    }
}
