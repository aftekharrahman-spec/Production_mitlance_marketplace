<?php

namespace App\Http\Controllers\Seller;

use App\Enums\GigMediaType;
use App\Enums\GigStatus;
use App\Http\Controllers\Controller;
use App\Models\Gig;
use App\Models\GigMedia;
use App\Models\GigPackage;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GigController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorize('viewAny', Gig::class);

        $statusFilter = $request->string('status')->toString();

        $allGigs = $user->gigs()
            ->with([
                'category:id,name',
                'subcategory:id,name',
                'media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            ])
            ->latest('updated_at')
            ->get();

        $counts = [
            'all' => $allGigs->count(),
            'active' => $allGigs->where('status', GigStatus::Active)->count(),
            'draft' => $allGigs->where('status', GigStatus::Draft)->count(),
            'pending_review' => $allGigs->where('status', GigStatus::PendingReview)->count(),
            'paused' => $allGigs->where('status', GigStatus::Paused)->count(),
            'requires_modification' => $allGigs->where('status', GigStatus::RequiresModification)->count(),
            'rejected' => $allGigs->where('status', GigStatus::Rejected)->count(),
        ];

        $filtered = $statusFilter && isset($counts[$statusFilter]) && $statusFilter !== 'all'
            ? $allGigs->filter(fn (Gig $g) => $g->status->value === $statusFilter)->values()
            : $allGigs;

        $usedSlots = $allGigs->filter(fn (Gig $g) => $g->status->countsTowardLimit())->count();
        $maxSlots = $user->sellerLevel()->maxActiveGigs();

        return Inertia::render('seller/gigs/index', [
            'gigs' => $filtered->map(function (Gig $gig) {
                /** @var GigMedia|null $cover */
                $cover = $gig->media->first();

                return [
                    'id' => $gig->id,
                    'title' => $gig->title,
                    'slug' => $gig->slug,
                    'status' => $gig->status->value,
                    'status_label' => $gig->status->label(),
                    'rejection_reason' => $gig->rejection_reason,
                    'current_step' => $gig->current_step,
                    'completed_steps' => $gig->completed_steps ?? [],
                    'category' => $gig->category?->name,
                    'subcategory' => $gig->subcategory?->name,
                    'min_price_cents' => $gig->min_price_cents,
                    'cover_url' => $cover ? ($cover->thumbnail_url ?? $cover->url) : null,
                    'impressions_count' => $gig->impressions_count,
                    'clicks_count' => $gig->clicks_count,
                    'orders_count' => $gig->orders_count,
                    'saves_count' => $gig->saves_count,
                    'ranking_score' => round((float) $gig->ranking_score, 1),
                    'is_featured' => (bool) $gig->is_featured,
                    'updated_at' => $gig->updated_at?->toIso8601String(),
                ];
            }),
            'counts' => $counts,
            'activeFilter' => $statusFilter ?: 'all',
            'gigLimit' => [
                'used' => $usedSlots,
                'max' => $maxSlots,
                'level' => $user->sellerLevel()->label(),
            ],
            'verifications' => $user->verificationChecklist(),
        ]);
    }

    public function preview(Request $request, Gig $gig): Response
    {
        $this->authorize('view', $gig);

        $gig->load([
            'seller.sellerProfile.skills',
            'category:id,name,slug',
            'subcategory:id,name,slug',
            'serviceType:id,name,slug',
            'packages',
            'extras',
            'faqs',
            'tags',
            'requirements',
            'metadataValues.attribute',
            'metadataValues.option',
            'media',
        ]);

        $featureLabels = $gig->subcategory
            ? $gig->subcategory->packageFeatures()->pluck('label', 'key')->all()
            : [];

        /** @var SellerProfile|null $sellerProfile */
        $sellerProfile = $gig->seller->sellerProfile;

        return Inertia::render('gigs/show', [
            'isPreview' => true,
            'gig' => [
                'id' => $gig->id,
                'title' => $gig->title,
                'slug' => $gig->slug,
                'status' => $gig->status->value,
                'status_label' => $gig->status->label(),
                'has_three_packages' => $gig->has_three_packages,
                'description_html' => $gig->description_html,
                'category' => $gig->category?->only(['id', 'name', 'slug']),
                'subcategory' => $gig->subcategory?->only(['id', 'name', 'slug']),
                'service_type' => $gig->serviceType?->only(['id', 'name', 'slug']),
                'tags' => $gig->tags->pluck('tag')->values(),
                'metadata' => $gig->metadataValues
                    ->groupBy(fn ($mv) => $mv->attribute->name)
                    ->map(fn ($items) => $items->map(fn ($mv) => $mv->option->label)->values()),
                'packages' => $gig->packages
                    ->where('is_active', true)
                    ->sortBy(fn (GigPackage $p) => $p->tier->order())
                    ->values()
                    ->map(fn (GigPackage $p) => [
                        'tier' => $p->tier->value,
                        'label' => $p->tier->label(),
                        'name' => $p->name,
                        'description' => $p->description,
                        'delivery_days' => $p->delivery_days,
                        'revisions' => $p->revisions,
                        'price_cents' => $p->price_cents,
                        'features' => $p->features ?? [],
                    ]),
                'feature_labels' => $featureLabels,
                'extras' => $gig->extras->where('is_enabled', true)->values()->map(fn ($e) => [
                    'id' => $e->id,
                    'type' => $e->type->value,
                    'package_tier' => $e->package_tier?->value,
                    'title' => $e->title,
                    'description' => $e->description,
                    'price_cents' => $e->price_cents,
                    'extra_days' => $e->extra_days,
                ]),
                'faqs' => $gig->faqs->map(fn ($f) => ['id' => $f->id, 'question' => $f->question, 'answer' => $f->answer]),
                'requirements_count' => $gig->requirements->count(),
                'media' => $gig->media->map(fn (GigMedia $m) => [
                    'id' => $m->id,
                    'type' => $m->type->value,
                    'url' => $m->url,
                    'thumbnail_url' => $m->thumbnail_url,
                    'original_name' => $m->original_name,
                    'duration_seconds' => $m->duration_seconds,
                ]),
            ],
            'seller' => [
                'name' => $sellerProfile !== null ? $sellerProfile->display_name : $gig->seller->name,
                'username' => $gig->seller->username,
                'avatar' => $gig->seller->avatar,
                'country_code' => $gig->seller->country_code,
                'tagline' => $sellerProfile !== null ? ($sellerProfile->tagline ?? $gig->seller->headline) : $gig->seller->headline,
                'bio' => $sellerProfile?->bio,
                'level' => $gig->seller->sellerLevel()->label(),
                'languages' => $sellerProfile !== null ? $sellerProfile->languages : [],
                'skills' => $sellerProfile !== null ? $sellerProfile->skills->pluck('name')->values()->all() : [],
                'rating_avg' => $sellerProfile?->rating_avg,
                'reviews_count' => $sellerProfile !== null ? $sellerProfile->reviews_count : 0,
                'completed_orders_count' => $sellerProfile !== null ? $sellerProfile->completed_orders_count : 0,
            ],
        ]);
    }

    public function togglePause(Gig $gig): RedirectResponse
    {
        $this->authorize('update', $gig);

        if (! $gig->status->canTogglePause()) {
            return back()->with('error', __('Only active or paused gigs can be toggled.'));
        }

        $next = $gig->status === GigStatus::Active ? GigStatus::Paused : GigStatus::Active;
        $gig->forceFill(['status' => $next])->save();

        return back()->with('success', $next === GigStatus::Paused ? __('Gig paused.') : __('Gig is now active.'));
    }

    public function destroy(Gig $gig): RedirectResponse
    {
        $this->authorize('delete', $gig);

        $gig->delete();

        return redirect()->route('seller.gigs.index')->with('success', __('Gig deleted.'));
    }
}
