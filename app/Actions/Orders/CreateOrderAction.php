<?php

namespace App\Actions\Orders;

use App\Enums\GigPackageTier;
use App\Enums\GigStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Gig;
use App\Models\GigExtra;
use App\Models\GigPackage;
use App\Models\GigRequirement;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\OrderFeeCalculator;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateOrderAction
{
    public function __construct(
        private readonly OrderFeeCalculator $calculator,
        private readonly PaymentGatewayManager $gateways,
    ) {}

    /**
     * @param  list<int>  $extraIds
     * @return array{order: Order, payment: Payment, redirect_url: string}
     */
    public function execute(
        User $buyer,
        Gig $gig,
        GigPackageTier $tier,
        array $extraIds = [],
        ?string $preferredGateway = null,
    ): array {
        if ($buyer->isStaff() || $buyer->id === $gig->user_id) {
            throw ValidationException::withMessages([
                'gig' => __('You cannot place an order on your own gig.'),
            ]);
        }

        if ($gig->status !== GigStatus::Active) {
            throw ValidationException::withMessages([
                'gig' => __('This gig is not currently accepting orders.'),
            ]);
        }

        /** @var GigPackage|null $package */
        $package = $gig->packages()
            ->where('tier', $tier->value)
            ->where('is_active', true)
            ->first();

        if (! $package) {
            throw ValidationException::withMessages([
                'tier' => __('Selected package tier is not available.'),
            ]);
        }

        $extras = $extraIds !== []
            ? $gig->extras()->where('is_enabled', true)->whereIn('id', $extraIds)->get()
            : collect();

        $extrasCents = (int) $extras->sum(fn (GigExtra $extra) => $extra->price_cents);
        $extraDays = (int) $extras->sum(fn (GigExtra $extra) => $extra->extra_days);

        $breakdown = $this->calculator->calculate(
            unitPriceCents: $package->price_cents,
            extrasCents: $extrasCents,
            baseDeliveryDays: $package->delivery_days,
            extraDeliveryDays: $extraDays,
        );

        $requirementsSnapshot = $gig->requirements()
            ->orderBy('sort_order')
            ->get()
            ->map(fn (GigRequirement $req) => [
                'id' => $req->id,
                'question' => $req->question,
                'type' => $req->type->value,
                'options' => $req->options,
                'allow_multiple' => $req->allow_multiple,
                'is_required' => $req->is_required,
            ])
            ->values()
            ->all();

        $extrasSnapshot = $extras->map(fn (GigExtra $extra) => [
            'id' => $extra->id,
            'title' => $extra->title,
            'price_cents' => $extra->price_cents,
            'extra_days' => $extra->extra_days,
        ])->values()->all();

        $gateway = $this->gateways->resolve($preferredGateway);

        [$order, $payment] = DB::transaction(function () use (
            $buyer,
            $gig,
            $tier,
            $package,
            $breakdown,
            $extrasSnapshot,
            $requirementsSnapshot,
            $gateway,
        ) {
            $order = Order::query()->create([
                'order_number' => Order::generateOrderNumber(),
                'buyer_id' => $buyer->id,
                'seller_id' => $gig->user_id,
                'gig_id' => $gig->id,
                'package_tier' => $tier->value,
                'gig_title' => $gig->title,
                'package_name' => $package->name,
                'package_description' => $package->description,
                'unit_price_cents' => $breakdown['unit_price_cents'],
                'extras_cents' => $breakdown['extras_cents'],
                'subtotal_cents' => $breakdown['subtotal_cents'],
                'buyer_fee_cents' => $breakdown['buyer_fee_cents'],
                'seller_commission_cents' => $breakdown['seller_commission_cents'],
                'seller_net_cents' => $breakdown['seller_net_cents'],
                'total_cents' => $breakdown['total_cents'],
                'currency' => 'USD',
                'delivery_days' => $breakdown['delivery_days'],
                'extra_days' => 0,
                'revisions_allowed' => $package->revisions,
                'revisions_used' => 0,
                'extras_snapshot' => $extrasSnapshot,
                'requirements_snapshot' => $requirementsSnapshot,
                'status' => OrderStatus::PendingPayment,
            ]);

            $payment = Payment::query()->create([
                'order_id' => $order->id,
                'buyer_id' => $buyer->id,
                'gateway' => $gateway->driver(),
                'idempotency_key' => 'ord_'.$order->id.'_'.Str::uuid()->toString(),
                'amount_cents' => $order->total_cents,
                'currency' => $order->currency,
                'status' => PaymentStatus::Pending,
            ]);

            $order->recordEvent(
                actorId: $buyer->id,
                type: 'order_created',
                summary: "Order {$order->order_number} placed for {$package->name} package.",
            );

            return [$order, $payment];
        });

        $checkout = $gateway->createCheckout(
            order: $order,
            payment: $payment,
            successUrl: route('orders.pay.return', ['order' => $order->id, 'session_id' => '{CHECKOUT_SESSION_ID}']),
            cancelUrl: route('orders.pay', $order),
        );

        $payment->forceFill(['provider_session_id' => $checkout['session_id']])->save();

        return [
            'order' => $order->fresh(),
            'payment' => $payment->fresh(),
            'redirect_url' => $checkout['redirect_url'],
        ];
    }
}
