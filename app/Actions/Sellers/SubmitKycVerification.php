<?php

namespace App\Actions\Sellers;

use App\Enums\KycDocumentType;
use App\Enums\KycStatus;
use App\Models\KycVerification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubmitKycVerification
{
    /**
     * @throws ValidationException
     */
    public function handle(
        User $user,
        KycDocumentType $documentType,
        string $documentNumber,
        string $countryCode,
        UploadedFile $front,
        ?UploadedFile $back,
        UploadedFile $selfie,
    ): KycVerification {
        $latest = $user->latestKycVerification();
        if ($latest && $latest->status === KycStatus::Approved) {
            throw ValidationException::withMessages([
                'document_type' => __('Your identity is already verified.'),
            ]);
        }

        if ($latest && $latest->status === KycStatus::Pending) {
            throw ValidationException::withMessages([
                'document_type' => __('A KYC verification request is already under review.'),
            ]);
        }

        $dir = "kyc/{$user->id}";
        $frontPath = $front->store($dir, 'local');
        $selfiePath = $selfie->store($dir, 'local');
        $backPath = $back ? $back->store($dir, 'local') : null;

        if ($frontPath === false || $selfiePath === false || ($back && $backPath === false)) {
            throw ValidationException::withMessages([
                'front' => __('Failed to store uploaded verification documents securely.'),
            ]);
        }

        $cleanNumber = preg_replace('/\s+/', '', trim($documentNumber)) ?? trim($documentNumber);
        $last4 = mb_substr($cleanNumber, -4);

        return DB::transaction(function () use ($user, $documentType, $cleanNumber, $last4, $countryCode, $frontPath, $backPath, $selfiePath) {
            return $user->kycVerifications()->create([
                'document_type' => $documentType,
                'document_number_last4' => $last4,
                'document_number_encrypted' => $cleanNumber,
                'country_code' => strtoupper($countryCode),
                'front_path' => $frontPath,
                'back_path' => $backPath,
                'selfie_path' => $selfiePath,
            ]);
        });
    }
}
