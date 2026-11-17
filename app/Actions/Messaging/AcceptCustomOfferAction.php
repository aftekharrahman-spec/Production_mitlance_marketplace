<?php

namespace App\Actions\Messaging;

use App\Enums\CustomOfferStatus;
use App\Enums\GigPackageTier;
use App\Enums\MessageType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\CustomOffer;
use App\Models\Message;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\OrderFeeCalculator;
use App\Services\Payments\PaymentGatewayManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AcceptCustomOfferAction
{
    public function __construct(
        private readonly OrderFeeCalculator $calculator,
        private readonly PaymentGatewayManager $gateways,
    ) {}

    /**
     * @return array{order: Order, payment: Payment, redirect_url: string}
     */
    public function execute(CustomOffer $offer, User $buyer, ?string $preferredGateway = null): array
    {
        if ($offer->status === CustomOfferStatus::Pending && $offer->isExpired()) {
            $offer->forceFill(['status' => CustomOfferStatus::Expired])->save();

            throw ValidationException::withMessages([
                'offer' => __('This custom offer has expired.'),
            ]);
        }

        $gateway = $this->gateways->resolve($preferredGateway);

        [$order, $payment, $sellerId] = DB::transaction(function () use ($offer, $buyer, $gateway) {
            /** @var CustomOffer $lockedOffer */
            $lockedOffer = CustomOffer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            if ($lockedOffer->status !== CustomOfferStatus::Pending) {
                throw ValidationException::withMessages([
                    'offer' => __('This custom offer is no longer available.'),
                ]);
            }

            if ($lockedOffer->isExpired()) {
                throw ValidationException::withMessages([
                    'offer' => __('This custom offer has expired.'),
                ]);
            }

            $breakdown = $this->calculator->calculate(
                unitPriceCents: $lockedOffer->price_cents,
                extrasCents: 0,
                baseDeliveryDays: $lockedOffer->delivery_days,
            );

            $order = Order::query()->create([
                'order_number' => Order::generateOrderNumber(),
                'buyer_id' => $buyer->id,
                'seller_id' => $lockedOffer->seller_id,
                'gig_id' => $lockedOffer->gig_id,
                'package_tier' => GigPackageTier::Basic->value,
                'gig_title' => $lockedOffer->title,
                'package_name' => 'Custom Offer',
                'package_description' => Str::limit($lockedOffer->description, 250),
                'unit_price_cents' => $breakdown['unit_price_cents'],
                'extras_cents' => 0,
                'subtotal_cents' => $breakdown['subtotal_cents'],
                'buyer_fee_cents' => $breakdown['buyer_fee_cents'],
                'seller_commission_cents' => $breakdown['seller_commission_cents'],
                'seller_net_cents' => $breakdown['seller_net_cents'],
                'total_cents' => $breakdown['total_cents'],
                'currency' => 'USD',
                'delivery_days' => $breakdown['delivery_days'],
                'extra_days' => 0,
                'revisions_allowed' => $lockedOffer->revisions,
                'revisions_used' => 0,
                'extras_snapshot' => [],
                'requirements_snapshot' => [],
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
                summary: "Order {$order->order_number} created from accepted Custom Offer.",
                meta: ['custom_offer_id' => $lockedOffer->id],
            );

            $lockedOffer->forceFill([
                'status' => CustomOfferStatus::Accepted,
                'order_id' => $order->id,
                'responded_at' => CarbonImmutable::now(),
            ])->save();

            /** @var Message $sysMessage */
            $sysMessage = Message::query()->create([
                'conversation_id' => $lockedOffer->conversation_id,
                'sender_id' => $buyer->id,
                'type' => MessageType::System,
                'body' => "Accepted custom offer \"{$lockedOffer->title}\" — Order {$order->order_number} awaiting escrow payment.",
                'custom_offer_id' => $lockedOffer->id,
            ]);

            Conversation::query()->whereKey($lockedOffer->conversation_id)->update([
                'last_message_id' => $sysMessage->id,
                'last_message_at' => $sysMessage->created_at,
            ]);

            MessageSent::dispatch($lockedOffer->conversation_id, $sysMessage->id, $buyer->id, MessageType::System->value);

            return [$order, $payment, $lockedOffer->seller_id];
        });

        $checkout = $gateway->createCheckout(
            order: $order,
            payment: $payment,
            successUrl: route('orders.pay.return', ['order' => $order->id, 'session_id' => '{CHECKOUT_SESSION_ID}']),
            cancelUrl: route('orders.pay', $order),
        );

        $payment->forceFill(['provider_session_id' => $checkout['session_id']])->save();

        $seller = User::query()->find($sellerId);
        if ($seller) {
            $seller->notify(new MarketplaceAlert(
                category: 'offers',
                title: 'Custom Offer Accepted',
                body: "{$buyer->name} accepted your custom offer \"{$offer->title}\" ({$order->order_number}).",
                actionUrl: route('orders.show', $order, absolute: false),
                actionLabel: 'View Order',
                meta: ['order_id' => $order->id, 'custom_offer_id' => $offer->id],
            ));
        }

        return [
            'order' => $order->fresh(),
            'payment' => $payment->fresh(),
            'redirect_url' => $checkout['redirect_url'],
        ];
    }
}
