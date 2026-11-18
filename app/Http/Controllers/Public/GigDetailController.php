<?php

namespace App\Http\Controllers\Public;

use App\Enums\GigMediaType;
use App\Http\Controllers\Controller;
use App\Models\Gig;
use App\Models\GigMedia;
use App\Models\GigPackage;
use App\Models\Review;
use App\Models\SellerProfile;
use App\Models\User;
use App\Presenters\GigCardPresenter;
use App\Services\Ranking\GigTelemetryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class GigDetailController extends Controller
{
    public function show(Request $request, string $username, string $slug, GigTelemetryService $telemetry): Response
    {
        $seller = User::marketplaceMembers()
            ->where('username', strtolower($username))
            ->where('status', 'active')
            ->firstOrFail();

        $gig = Gig::query()
            ->where('user_id', $seller->id)
            ->where('slug', $slug)
            ->with([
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
                'reviews.reviewer:id,name,username,avatar_path,country_code',
            ])
            ->firstOrFail();

        if (! $gig->status->isPubliclyVisible() && ! Gate::allows('view', $gig)) {
            abort(404);
        }

        // Track impression and click-through once per session per gig to avoid refresh inflation.
        $trackImpression = false;
        $trackClick = false;
        $sessionKey = "viewed_gig_{$gig->id}";
        if ($gig->status->isPubliclyVisible() && ! $request->session()->has($sessionKey)) {
            $trackImpression = true;
            $request->session()->put($sessionKey, true);
        }

        $clickSessionKey = "clicked_gig_{$gig->id}";
        if ($gig->status->isPubliclyVisible() && ! $request->session()->has($clickSessionKey)) {
            $trackClick = true;
            $request->session()->put($clickSessionKey, true);
        }

        if ($trackImpression || $trackClick) {
            $telemetry->recordViewTelemetry($gig, $trackImpression, $trackClick);
        }

        $featureLabels = $gig->subcategory
            ? $gig->subcategory->packageFeatures()->pluck('label', 'key')->all()
            : [];

        $related = Gig::query()
            ->active()
            ->where('id', '!=', $gig->id)
            ->when($gig->category_id, fn ($q) => $q->where('category_id', $gig->category_id))
            ->with([
                'seller:id,name,username,avatar_path,country_code,last_seen_at',
                'seller.sellerProfile:id,user_id,display_name,level,rating_avg,reviews_count',
                'category:id,name,slug',
                'subcategory:id,name,slug',
                'packages' => fn ($q) => $q->where('is_active', true),
                'media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            ])
            ->orderByDesc('is_featured')
            ->orderByDesc('ranking_score')
            ->orderByDesc('orders_count')
            ->limit(3)
            ->get();

        $viewer = $request->user();
        $isSaved = $viewer && ! $viewer->isStaff()
            ? $viewer->savedGigs()->where('gigs.id', $gig->id)->exists()
            : false;

        /** @var SellerProfile|null $sellerProfile */
        $sellerProfile = $gig->seller->sellerProfile;

        return Inertia::render('gigs/show', [
            'isPreview' => ! $gig->status->isPubliclyVisible(),
            'isSaved' => $isSaved,
            'gig' => [
                'id' => $gig->id,
                'title' => $gig->title,
                'slug' => $gig->slug,
                'status' => $gig->status->value,
                'status_label' => $gig->status->label(),
                'has_three_packages' => $gig->has_three_packages,
                'description_html' => $gig->description_html,
                'description_text' => $gig->description_text,
                'min_price_cents' => $gig->min_price_cents,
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
                'is_online' => $gig->seller->isOnline(),
            ],
            'reviews' => $gig->reviews->take(10)->map(fn (Review $r) => [
                'id' => $r->id,
                'reviewer_name' => $r->reviewer->name,
                'reviewer_username' => $r->reviewer->username,
                'reviewer_avatar' => $r->reviewer->avatar,
                'country_code' => $r->reviewer->country_code,
                'overall_rating' => $r->overall_rating,
                'rating_communication' => $r->rating_communication,
                'rating_quality' => $r->rating_quality,
                'rating_value' => $r->rating_value,
                'comment' => $r->comment,
                'reply' => $r->reply,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values(),
            'relatedGigs' => GigCardPresenter::collection($related, $viewer),
        ]);
    }
}
