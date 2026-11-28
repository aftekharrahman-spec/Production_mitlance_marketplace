<?php

namespace App\Http\Controllers\Seller;

use App\Actions\Gigs\PublishGig;
use App\Actions\Gigs\SaveGigStep1Overview;
use App\Actions\Gigs\SaveGigStep2Pricing;
use App\Actions\Gigs\SaveGigStep3Description;
use App\Actions\Gigs\SaveGigStep4Requirements;
use App\Actions\Gigs\SaveGigStep5Gallery;
use App\Enums\GigStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gigs\Step1OverviewRequest;
use App\Http\Requests\Gigs\Step2PricingRequest;
use App\Http\Requests\Gigs\Step3DescriptionRequest;
use App\Http\Requests\Gigs\Step4RequirementsRequest;
use App\Http\Requests\Gigs\Step5GalleryRequest;
use App\Models\AiGigGeneration;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigMedia;
use App\Models\GigPackage;
use App\Models\GigTag;
use App\Models\User;
use App\Services\Ai\MitlanceAiGigArchitectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GigWizardController extends Controller
{
    public function create(Request $request): Response
    {
        $this->authorize('create', Gig::class);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('seller/gigs/wizard', $this->wizardProps($user, null, 1, $request));
    }

    public function edit(Request $request, Gig $gig): Response
    {
        $this->authorize('update', $gig);

        /** @var User $user */
        $user = $request->user();
        $step = max(1, min(6, (int) $request->integer('step', $gig->current_step)));

        return Inertia::render('seller/gigs/wizard', $this->wizardProps($user, $gig, $step, $request));
    }

    public function storeStep1(Step1OverviewRequest $request, SaveGigStep1Overview $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $gig = $action->handle($user, $request->validated());

        return redirect()->route('seller.gigs.edit', ['gig' => $gig, 'step' => 2])
            ->with('success', __('Step 1 saved. Now configure your packages & pricing.'));
    }

    public function updateStep1(Step1OverviewRequest $request, Gig $gig, SaveGigStep1Overview $action): RedirectResponse
    {
        $this->authorize('update', $gig);

        /** @var User $user */
        $user = $request->user();
        $action->handle($user, $request->validated(), $gig);

        return redirect()->route('seller.gigs.edit', ['gig' => $gig, 'step' => 2])
            ->with('success', __('Overview saved.'));
    }

    public function updateStep2(Step2PricingRequest $request, Gig $gig, SaveGigStep2Pricing $action): RedirectResponse
    {
        $this->authorize('update', $gig);
        $action->handle($gig, $request->validated());

        return redirect()->route('seller.gigs.edit', ['gig' => $gig, 'step' => 3])
            ->with('success', __('Scope & pricing saved.'));
    }

    public function updateStep3(Step3DescriptionRequest $request, Gig $gig, SaveGigStep3Description $action): RedirectResponse
    {
        $this->authorize('update', $gig);
        $action->handle($gig, $request->validated());

        return redirect()->route('seller.gigs.edit', ['gig' => $gig, 'step' => 4])
            ->with('success', __('Description & FAQs saved.'));
    }

    public function updateStep4(Step4RequirementsRequest $request, Gig $gig, SaveGigStep4Requirements $action): RedirectResponse
    {
        $this->authorize('update', $gig);
        $action->handle($gig, $request->validated());

        return redirect()->route('seller.gigs.edit', ['gig' => $gig, 'step' => 5])
            ->with('success', __('Buyer requirements saved.'));
    }

    public function updateStep5(Step5GalleryRequest $request, Gig $gig, SaveGigStep5Gallery $action): RedirectResponse
    {
        $this->authorize('update', $gig);
        $action->handle($gig, $request->validated());

        return redirect()->route('seller.gigs.edit', ['gig' => $gig, 'step' => 6])
            ->with('success', __('Gallery saved. Review & publish your gig!'));
    }

    public function publish(Request $request, Gig $gig, PublishGig $action): RedirectResponse
    {
        $this->authorize('publish', $gig);

        /** @var User $user */
        $user = $request->user();
        $published = $action->handle($gig, $user);

        $message = $published->status === GigStatus::Active
            ? __('Congratulations! Your gig is now live on Hirely.')
            : __('Your gig has been submitted for moderation review!');

        return redirect()->route('seller.gigs.index')->with('success', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function wizardProps(User $seller, ?Gig $gig, int $activeStep, Request $request): array
    {
        $taxonomy = Category::query()
            ->where('level', 1)
            ->where('is_active', true)
            ->with([
                'children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->with([
                    'children' => fn ($sq) => $sq->where('is_active', true)->orderBy('sort_order'),
                    'metadataAttributes.options',
                    'packageFeatures',
                ]),
            ])
            ->orderBy('sort_order')
            ->get()
            ->values()
            ->all();

        $serializedTaxonomy = array_map(fn (Category $cat) => [
            'id' => $cat->id,
            'name' => $cat->name,
            'slug' => $cat->slug,
            'subcategories' => array_map(fn (Category $sub) => [
                'id' => $sub->id,
                'name' => $sub->name,
                'slug' => $sub->slug,
                'service_type_required' => $sub->service_type_required,
                'service_types' => array_map(fn (Category $srv) => [
                    'id' => $srv->id,
                    'name' => $srv->name,
                ], $sub->children->all()),
                'metadata_attributes' => array_map(fn ($attr) => [
                    'id' => $attr->id,
                    'name' => $attr->name,
                    'selection_type' => $attr->selection_type,
                    'is_required' => $attr->is_required,
                    'min_selections' => $attr->min_selections,
                    'max_selections' => $attr->max_selections,
                    'options' => array_map(fn ($opt) => [
                        'id' => $opt->id,
                        'label' => $opt->label,
                    ], $attr->options->all()),
                ], $sub->metadataAttributes->all()),
                'package_features' => array_map(fn ($feat) => [
                    'key' => $feat->key,
                    'label' => $feat->label,
                    'value_type' => $feat->value_type,
                    'max_value' => $feat->max_value,
                ], $sub->packageFeatures->all()),
            ], $cat->children->all()),
        ], $taxonomy);

        $popularTags = GigTag::query()
            ->selectRaw('tag, COUNT(*) as total')
            ->groupBy('tag')
            ->orderByDesc('total')
            ->limit(12)
            ->pluck('tag')
            ->all();

        if (count($popularTags) < 6) {
            $popularTags = array_values(array_unique(array_merge($popularTags, [
                'laravel', 'react', 'saas', 'logo design', 'ui ux', 'figma', 'ai agent', 'seo', 'brand identity', 'mobile app',
            ])));
        }

        $gigData = null;
        if ($gig) {
            $gig->load(['metadataValues', 'tags', 'packages', 'extras', 'faqs', 'requirements', 'media']);

            $metadataMap = [];
            foreach ($gig->metadataValues as $mv) {
                $metadataMap[$mv->attribute_id][] = $mv->option_id;
            }

            $gigData = [
                'id' => $gig->id,
                'title' => $gig->title,
                'slug' => $gig->slug,
                'status' => $gig->status->value,
                'status_label' => $gig->status->label(),
                'rejection_reason' => $gig->rejection_reason,
                'category_id' => $gig->category_id,
                'subcategory_id' => $gig->subcategory_id,
                'service_type_id' => $gig->service_type_id,
                'metadata' => $metadataMap,
                'tags' => $gig->tags->pluck('tag')->values(),
                'has_three_packages' => $gig->has_three_packages,
                'packages' => $gig->packages->keyBy(fn (GigPackage $p) => $p->tier->value)->map(fn (GigPackage $p) => [
                    'name' => $p->name,
                    'description' => $p->description,
                    'delivery_days' => $p->delivery_days,
                    'revisions' => $p->revisions,
                    'price_dollars' => (int) ($p->price_cents / 100),
                    'features' => $p->features ?? [],
                    'is_active' => $p->is_active,
                ]),
                'extras' => $gig->extras->map(fn ($e) => [
                    'id' => $e->id,
                    'type' => $e->type->value,
                    'package_tier' => $e->package_tier?->value,
                    'title' => $e->title,
                    'description' => $e->description ?? '',
                    'price_dollars' => (int) ($e->price_cents / 100),
                    'extra_days' => $e->extra_days,
                    'is_enabled' => $e->is_enabled,
                ])->values(),
                'description_html' => $gig->description_html ?? '',
                'faqs' => $gig->faqs->map(fn ($f) => ['question' => $f->question, 'answer' => $f->answer])->values(),
                'requirements' => $gig->requirements->map(fn ($r) => [
                    'question' => $r->question,
                    'type' => $r->type->value,
                    'options' => $r->options ?? [],
                    'allow_multiple' => $r->allow_multiple,
                    'is_required' => $r->is_required,
                ])->values(),
                'media' => $gig->media->map(fn (GigMedia $m) => [
                    'id' => $m->id,
                    'type' => $m->type->value,
                    'url' => $m->url,
                    'thumbnail_url' => $m->thumbnail_url,
                    'original_name' => $m->original_name,
                    'size_bytes' => $m->size_bytes,
                    'width' => $m->width,
                    'height' => $m->height,
                    'duration_seconds' => $m->duration_seconds,
                    'sort_order' => $m->sort_order,
                ])->values(),
                'originality_declared' => $gig->originality_declared_at !== null,
                'current_step' => $gig->current_step,
                'completed_steps' => $gig->completed_steps ?? [],
            ];
        }

        $aiArchitect = app(MitlanceAiGigArchitectService::class);
        $aiQuota = $aiArchitect->quotaSummaryFor($seller);
        $aiHistoryCount = AiGigGeneration::query()
            ->where('user_id', $seller->id)
            ->where('status', '!=', 'failed')
            ->count();

        return [
            'activeStep' => $activeStep,
            'gig' => $gigData,
            'taxonomy' => $serializedTaxonomy,
            'popularTags' => $popularTags,
            'verifications' => $seller->verificationChecklist(),
            'devOtp' => $request->session()->get('dev_otp'),
            'aiAgent' => [
                ...$aiQuota,
                'history_count' => $aiHistoryCount,
            ],
        ];
    }
}
