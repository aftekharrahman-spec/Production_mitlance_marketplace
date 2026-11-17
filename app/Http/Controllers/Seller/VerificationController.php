<?php

namespace App\Http\Controllers\Seller;

use App\Actions\Sellers\SubmitKycVerification;
use App\Enums\KycDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Seller\SaveTaxProfileRequest;
use App\Http\Requests\Seller\SubmitKycRequest;
use App\Models\User;
use App\Services\SmsVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    public function sendPhoneOtp(Request $request, SmsVerificationService $sms): RedirectResponse
    {
        $validated = $request->validate([
            'country_dial_code' => ['required', 'string', 'regex:/^\+\d{1,4}$/'],
            'phone_number' => ['required', 'string', 'regex:/^[\d\s\-()]{6,20}$/'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $result = $sms->sendOtp($user, $validated['country_dial_code'], $validated['phone_number']);

        $redirect = back()->with('success', __('Verification code sent to :code :num.', [
            'code' => $validated['country_dial_code'],
            'num' => $validated['phone_number'],
        ]));

        if ($result['dev_code'] !== null) {
            $redirect->with('dev_otp', $result['dev_code']);
        }

        return $redirect;
    }

    public function verifyPhoneOtp(Request $request, SmsVerificationService $sms): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $sms->verifyOtp($user, $validated['code']);

        return back()->with('success', __('Phone number verified.'));
    }

    public function submitKyc(SubmitKycRequest $request, SubmitKycVerification $submitKyc): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $submitKyc->handle(
            user: $user,
            documentType: KycDocumentType::from($request->validated('document_type')),
            documentNumber: $request->validated('document_number'),
            countryCode: $request->validated('country_code'),
            front: $request->file('front'),
            back: $request->file('back'),
            selfie: $request->file('selfie'),
        );

        return back()->with('success', __('Identity documents submitted for admin review.'));
    }

    public function saveTax(SaveTaxProfileRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();
        $taxId = preg_replace('/\s+/', '', trim($data['tax_id'])) ?? trim($data['tax_id']);

        $user->taxProfile()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'tax_classification' => $data['tax_classification'],
                'legal_name' => trim($data['legal_name']),
                'country_code' => strtoupper($data['country_code']),
                'tax_id_last4' => mb_substr($taxId, -4),
                'tax_id_encrypted' => $taxId,
                'address_line1' => trim($data['address_line1']),
                'city' => trim($data['city']),
                'postal_code' => trim($data['postal_code']),
                'is_us_person' => (bool) $data['is_us_person'],
                'w8_certified_at' => now(),
            ],
        );

        return back()->with('success', __('Tax profile saved.'));
    }
}
