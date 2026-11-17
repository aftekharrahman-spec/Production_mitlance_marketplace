<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Gigs\ModerateGig;
use App\Enums\GigMediaType;
use App\Enums\GigStatus;
use App\Http\Controllers\Controller;
use App\Models\Gig;
use App\Models\GigMedia;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GigModerationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('moderate', Gig::class);

        $status = $request->string('status', GigStatus::PendingReview->value)->toString();
        $allowed = [
            GigStatus::PendingReview->value,
            GigStatus::RequiresModification->value,
            GigStatus::Active->value,
            GigStatus::Rejected->value,
        ];
        if (! in_array($status, $allowed, true)) {
            $status = GigStatus::PendingReview->value;
        }

        $counts = Gig::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $gigs = Gig::query()
            ->where('status', $status)
            ->with([
                'seller:id,name,username,email',
                'category:id,name',
                'subcategory:id,name',
                'media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            ])
            ->latest('updated_at')
            ->get()
            ->map(function (Gig $gig) {
                /** @var GigMedia|null $cover */
                $cover = $gig->media->first();

                return [
                    'id' => $gig->id,
                    'title' => $gig->title,
                    'status' => $gig->status->value,
                    'status_label' => $gig->status->label(),
                    'rejection_reason' => $gig->rejection_reason,
                    'category' => $gig->category?->name,
                    'subcategory' => $gig->subcategory?->name,
                    'min_price_cents' => $gig->min_price_cents,
                    'cover_url' => $cover ? ($cover->thumbnail_url ?? $cover->url) : null,
                    'seller' => [
                        'name' => $gig->seller->name,
                        'username' => $gig->seller->username,
                        'email' => $gig->seller->email,
                    ],
                    'updated_at' => $gig->updated_at?->toIso8601String(),
                ];
            });

        return Inertia::render('admin/gigs/index', [
            'gigs' => $gigs,
            'activeStatus' => $status,
            'counts' => [
                'pending_review' => (int) ($counts[GigStatus::PendingReview->value] ?? 0),
                'requires_modification' => (int) ($counts[GigStatus::RequiresModification->value] ?? 0),
                'active' => (int) ($counts[GigStatus::Active->value] ?? 0),
                'rejected' => (int) ($counts[GigStatus::Rejected->value] ?? 0),
            ],
        ]);
    }

    public function moderate(Request $request, Gig $gig, ModerateGig $action): RedirectResponse
    {
        $this->authorize('moderate', Gig::class);

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                GigStatus::Active->value,
                GigStatus::RequiresModification->value,
                GigStatus::Rejected->value,
            ])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $moderator */
        $moderator = $request->user();

        $action->handle(
            gig: $gig,
            moderator: $moderator,
            decision: GigStatus::from($validated['status']),
            reason: $validated['reason'] ?? null,
        );

        return back()->with('success', __('Gig status updated to :status.', ['status' => GigStatus::from($validated['status'])->label()]));
    }
}
