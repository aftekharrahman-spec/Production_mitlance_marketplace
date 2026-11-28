<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Orders\CreateOrderAction;
use App\Enums\GigMediaType;
use App\Enums\GigPackageTier;
use App\Http\Controllers\Controller;
use App\Models\Gig;
use App\Models\GigExtra;
use App\Models\GigPackage;
use App\Models\PlatformSetting;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\OrderFeeCalculator;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class CheckoutController extends Controller
{
    public function show(
        Request $request,
        string $username,
        string $slug,
        OrderFeeCalculator $calculator,
        PaymentGatewayManager $gateways,
    ): Response|RedirectResponse {
        /** @var User $buyer */
        $buyer = $request->user();

        $seller = User::marketplaceMembers()
            ->where('username', strtolower($username))
            ->where('status', 'active')
            ->firstOrFail();

        $gig = Gig::query()
            ->active()
            ->where('user_id', $seller->id)
            ->where('slug', $slug)
            ->with([
                'seller:id,name,username,avatar_path,country_code',
                'seller.sellerProfile:id,user_id,display_name,level,rating_avg,reviews_count',
                'packages' => fn ($q) => $q->where('is_active', true)->orderBy('price_cents'),
                'extras' => fn ($q) => $q->where('is_enabled', true)->orderBy('sort_order'),
                'media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            ])
            ->withCount('requirements')
            ->firstOrFail();

        if ($gig->user_id === $buyer->id) {
            return redirect()
                ->route('gigs.show', ['username' => $seller->username, 'slug' => $gig->slug])
                ->with('error', __('You cannot purchase your own gig.'));
        }

        $requestedTier = $request->string('tier', 'basic')->toString();
        /** @var GigPackage|null $selectedPackage */
        $selectedPackage = $gig->packages->firstWhere('tier', GigPackageTier::tryFrom($requestedTier))
            ?? $gig->packages->first();

        abort_if(! $selectedPackage, 404);

        $rawExtras = $request->input('extras', []);
        $preselectedExtraIds = array_values(array_filter(array_map('intval', is_array($rawExtras) ? $rawExtras : explode(',', (string) $rawExtras))));
        $validExtraIds = $gig->extras->whereIn('id', $preselectedExtraIds)->pluck('id')->all();

        $cover = $gig->media->first();
        /** @var SellerProfile|null $sellerProfile */
        $sellerProfile = $gig->seller->sellerProfile;

        return Inertia::render('orders/checkout', [
            'gig' => [
                'id' => $gig->id,
                'title' => $gig->title,
                'slug' => $gig->slug,
                'cover_url' => $cover?->url,
                'requirements_count' => $gig->requirements_count,
                'seller' => [
                    'name' => $sellerProfile !== null ? $sellerProfile->display_name : $gig->seller->name,
                    'username' => $gig->seller->username,
                    'avatar' => $gig->seller->avatar,
                    'level' => $gig->seller->sellerLevel()->label(),
                ],
                'packages' => $gig->packages->map(fn (GigPackage $pkg) => [
                    'tier' => $pkg->tier->value,
                    'label' => $pkg->tier->label(),
                    'name' => $pkg->name,
                    'description' => $pkg->description,
                    'delivery_days' => $pkg->delivery_days,
                    'revisions' => $pkg->revisions,
                    'price_cents' => $pkg->price_cents,
                ])->values(),
                'extras' => $gig->extras->map(fn (GigExtra $extra) => [
                    'id' => $extra->id,
                    'title' => $extra->title,
                    'description' => $extra->description,
                    'price_cents' => $extra->price_cents,
                    'extra_days' => $extra->extra_days,
                ])->values(),
            ],
            'initialTier' => $selectedPackage->tier->value,
            'initialExtraIds' => $validExtraIds,
            'feeSchedule' => PlatformSetting::feeSchedule(),
            'stripeConfigured' => $gateways->isStripeConfigured(),
            'paymentGateway' => $gateways->publicState(),
            'sampleBreakdown' => $calculator->calculate($selectedPackage->price_cents, 0, $selectedPackage->delivery_days),
        ]);
    }

    public function store(
        Request $request,
        CreateOrderAction $createOrder,
        PaymentGatewayManager $gateways,
    ): HttpResponse|RedirectResponse {
        $data = $request->validate([
            'gig_id' => ['required', 'integer', 'exists:gigs,id'],
            'tier' => ['required', Rule::enum(GigPackageTier::class)],
            'extra_ids' => ['nullable', 'array'],
            'extra_ids.*' => ['integer', 'distinct'],
            'gateway' => ['nullable', Rule::in(['sandbox', 'stripe'])],
        ]);

        // Security invariant: block any attempt to force sandbox checkout when Stripe is active
        if (! $gateways->isSandboxAllowed() && ($data['gateway'] ?? null) === 'sandbox') {
            abort(403, 'Sandbox checkout is disabled while Stripe payment gateway is active.');
        }

        /** @var User $buyer */
        $buyer = $request->user();
        $gig = Gig::query()->findOrFail((int) $data['gig_id']);
        $tier = GigPackageTier::from((string) $data['tier']);
        $extraIds = array_values(array_map('intval', $data['extra_ids'] ?? []));

        $result = $createOrder->execute(
            buyer: $buyer,
            gig: $gig,
            tier: $tier,
            extraIds: $extraIds,
            preferredGateway: isset($data['gateway']) ? (string) $data['gateway'] : null,
        );

        /** @var string $redirectUrl */
        $redirectUrl = $result['redirect_url'];

        if (str_starts_with($redirectUrl, 'http') && ! str_starts_with($redirectUrl, url('/'))) {
            return Inertia::location($redirectUrl);
        }

        return redirect()->route('orders.pay', $result['order']);
    }
}
