<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\GigMediaType;
use App\Http\Controllers\Controller;
use App\Models\Gig;
use App\Models\User;
use App\Presenters\GigCardPresenter;
use App\Services\Ranking\GigRankingService;
use App\Services\Ranking\GigTelemetryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SavedGigController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $saved = $user->savedGigs()
            ->active()
            ->with([
                'seller:id,name,username,avatar_path,country_code,last_seen_at',
                'seller.sellerProfile:id,user_id,display_name,level,rating_avg,reviews_count',
                'category:id,name,slug',
                'subcategory:id,name,slug',
                'packages' => fn ($q) => $q->where('is_active', true),
                'media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            ])
            ->latest('saved_gigs.created_at')
            ->get();

        return Inertia::render('buyer/saved', [
            'gigs' => GigCardPresenter::collection($saved, $user),
        ]);
    }

    public function toggle(Request $request, Gig $gig, GigRankingService $rankingService, GigTelemetryService $telemetry): JsonResponse|RedirectResponse
    {
        abort_unless($gig->status->isPubliclyVisible(), 404);

        /** @var User $user */
        $user = $request->user();

        $changes = $user->savedGigs()->toggle($gig->id);
        $saved = count($changes['attached']) > 0;

        $telemetry->recordSaveChange($gig, $saved);
        $rankingService->recomputeGig($gig);

        if ($request->wantsJson()) {
            return response()->json(['saved' => $saved]);
        }

        return back()->with('success', $saved ? __('Saved to your list.') : __('Removed from saved gigs.'));
    }
}
