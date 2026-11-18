<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Gigs\ModerateGig;
use App\Enums\GigMediaType;
use App\Enums\GigStatus;
use App\Http\Controllers\Controller;
use App\Models\Gig;
use App\Models\GigMedia;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Ranking\GigRankingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GigModerationController extends Controller
{
    public function index(Request $request, GigRankingService $rankingService): Response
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
                'seller.sellerProfile',
                'category:id,name',
                'subcategory:id,name',
                'packages',
                'faqs',
                'tags',
                'requirements',
                'media' => fn ($q) => $q->orderBy('sort_order'),
            ])
            ->orderByDesc('is_featured')
            ->orderByDesc('ranking_score')
            ->latest('updated_at')
            ->get()
            ->map(function (Gig $gig) use ($rankingService) {
                if ($gig->ranking_breakdown === null) {
                    $gig = $rankingService->recomputeGig($gig);
                }

                /** @var GigMedia|null $cover */
                $cover = $gig->media->firstWhere('type', GigMediaType::Image);

                return [
                    'id' => $gig->id,
                    'title' => $gig->title,
                    'status' => $gig->status->value,
                    'status_label' => $gig->status->label(),
                    'rejection_reason' => $gig->rejection_reason,
                    'category' => $gig->category?->name,
                    'subcategory' => $gig->subcategory?->name,
                    'min_price_cents' => $gig->min_price_cents,
                    'impressions_count' => $gig->impressions_count,
                    'clicks_count' => $gig->clicks_count,
                    'orders_count' => $gig->orders_count,
                    'saves_count' => $gig->saves_count,
                    'ranking_score' => round((float) $gig->ranking_score, 2),
                    'ranking_breakdown' => $gig->ranking_breakdown,
                    'is_featured' => (bool) $gig->is_featured,
                    'admin_boost_score' => round((float) $gig->admin_boost_score, 2),
                    'ranked_at' => $gig->ranked_at?->toIso8601String(),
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
            'rankingRules' => PlatformSetting::gigRankingRules(),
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

    public function updateRanking(Request $request, Gig $gig, GigRankingService $rankingService, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('moderate', Gig::class);

        $validated = $request->validate([
            'is_featured' => ['required', 'boolean'],
            'admin_boost_score' => ['required', 'numeric', 'min:-25', 'max:25'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        $gig->forceFill([
            'is_featured' => (bool) $validated['is_featured'],
            'admin_boost_score' => round((float) $validated['admin_boost_score'], 2),
        ])->save();

        $gig = $rankingService->recomputeGig($gig);

        $audit->log(
            action: 'gig.ranking_updated',
            summary: "Updated ranking controls for gig #{$gig->id} (score: {$gig->ranking_score})",
            actor: $actor,
            metadata: [
                'gig_id' => $gig->id,
                'is_featured' => $gig->is_featured,
                'admin_boost_score' => $gig->admin_boost_score,
                'ranking_score' => $gig->ranking_score,
            ],
        );

        return back()->with('success', __('Gig ranking controls updated (new score: :score).', ['score' => number_format($gig->ranking_score, 1)]));
    }

    public function updateRankingRules(Request $request, GigRankingService $rankingService, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('moderate', Gig::class);

        $validated = $request->validate([
            'rating_weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'reliability_weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'conversion_weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'authority_weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'quality_weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'freshness_weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'bayesian_prior_weight' => ['required', 'numeric', 'min:1', 'max:50'],
            'bayesian_prior_mean' => ['required', 'numeric', 'min:1', 'max:5'],
            'honeymoon_days' => ['required', 'integer', 'min:1', 'max:90'],
            'online_boost' => ['required', 'numeric', 'min:0', 'max:25'],
            'featured_boost' => ['required', 'numeric', 'min:0', 'max:30'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        $payload = [
            'rating_weight' => (float) $validated['rating_weight'],
            'reliability_weight' => (float) $validated['reliability_weight'],
            'conversion_weight' => (float) $validated['conversion_weight'],
            'authority_weight' => (float) $validated['authority_weight'],
            'quality_weight' => (float) $validated['quality_weight'],
            'freshness_weight' => (float) $validated['freshness_weight'],
            'bayesian_prior_weight' => (float) $validated['bayesian_prior_weight'],
            'bayesian_prior_mean' => (float) $validated['bayesian_prior_mean'],
            'honeymoon_days' => (int) $validated['honeymoon_days'],
            'online_boost' => (float) $validated['online_boost'],
            'featured_boost' => (float) $validated['featured_boost'],
        ];

        PlatformSetting::setValue('gig_ranking_rules', $payload);
        $count = $rankingService->recomputeAll();

        $audit->log(
            action: 'gig.ranking_rules_updated',
            summary: "Updated Fiverr-style gig ranking algorithm weights and recomputed {$count} gigs",
            actor: $actor,
            metadata: $payload,
        );

        return back()->with('success', __('Gig ranking algorithm weights saved and :count gigs recomputed.', ['count' => $count]));
    }

    public function recomputeAll(Request $request, GigRankingService $rankingService, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('moderate', Gig::class);

        /** @var User $actor */
        $actor = $request->user();

        $count = $rankingService->recomputeAll();

        $audit->log(
            action: 'gig.rankings_recomputed',
            summary: "Triggered full marketplace gig ranking recomputation ({$count} gigs)",
            actor: $actor,
            metadata: ['recomputed_count' => $count],
        );

        return back()->with('success', __('Recomputed ranking scores for :count marketplace gigs.', ['count' => $count]));
    }
}
