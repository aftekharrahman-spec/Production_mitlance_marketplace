<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Sellers\ReviewKycVerification;
use App\Enums\KycStatus;
use App\Http\Controllers\Controller;
use App\Models\KycVerification;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KycModerationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('review', KycVerification::class);

        $status = $request->string('status', KycStatus::Pending->value)->toString();
        $allowed = array_map(fn (KycStatus $s) => $s->value, KycStatus::cases());
        if (! in_array($status, $allowed, true)) {
            $status = KycStatus::Pending->value;
        }

        $counts = KycVerification::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $items = KycVerification::query()
            ->where('status', $status)
            ->with('user:id,name,username,email,country_code')
            ->latest('id')
            ->get()
            ->map(fn (KycVerification $kyc) => [
                'id' => $kyc->id,
                'document_type' => $kyc->document_type->label(),
                'document_number_last4' => $kyc->document_number_last4,
                'country_code' => $kyc->country_code,
                'status' => $kyc->status->value,
                'status_label' => $kyc->status->label(),
                'rejection_reason' => $kyc->rejection_reason,
                'has_back' => $kyc->back_path !== null,
                'created_at' => $kyc->created_at?->toIso8601String(),
                'user' => [
                    'id' => $kyc->user->id,
                    'name' => $kyc->user->name,
                    'username' => $kyc->user->username,
                    'email' => $kyc->user->email,
                ],
            ]);

        return Inertia::render('admin/kyc/index', [
            'submissions' => $items,
            'activeStatus' => $status,
            'counts' => [
                'pending' => (int) ($counts[KycStatus::Pending->value] ?? 0),
                'approved' => (int) ($counts[KycStatus::Approved->value] ?? 0),
                'rejected' => (int) ($counts[KycStatus::Rejected->value] ?? 0),
            ],
        ]);
    }

    public function document(KycVerification $kyc, string $side): StreamedResponse
    {
        $this->authorize('viewDocument', $kyc);

        $path = match ($side) {
            'front' => $kyc->front_path,
            'back' => $kyc->back_path,
            'selfie' => $kyc->selfie_path,
            default => null,
        };

        abort_if(! $path || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function review(Request $request, KycVerification $kyc, ReviewKycVerification $action): RedirectResponse
    {
        $this->authorize('review', KycVerification::class);

        $validated = $request->validate([
            'status' => ['required', Rule::in([KycStatus::Approved->value, KycStatus::Rejected->value])],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $reviewer */
        $reviewer = $request->user();

        $action->handle(
            kyc: $kyc,
            reviewer: $reviewer,
            decision: KycStatus::from($validated['status']),
            reason: $validated['rejection_reason'] ?? null,
        );

        return back()->with('success', $validated['status'] === KycStatus::Approved->value
            ? __('KYC approved.')
            : __('KYC rejected with feedback.'));
    }
}
