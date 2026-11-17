<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Messaging\AcceptCustomOfferAction;
use App\Enums\CustomOfferStatus;
use App\Enums\GigStatus;
use App\Enums\MessageType;
use App\Events\MessageSent;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\CustomOffer;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\Messaging\MessageSafetyScanner;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class CustomOfferController extends Controller
{
    public function store(
        Request $request,
        Conversation $conversation,
        MessageSafetyScanner $scanner,
    ): RedirectResponse {
        Gate::authorize('sendOffer', $conversation);

        /** @var User $seller */
        $seller = $request->user();

        $data = $request->validate([
            'gig_id' => [
                'required',
                'integer',
                Rule::exists('gigs', 'id')->where(fn ($q) => $q->where('user_id', $seller->id)->where('status', GigStatus::Active->value)),
            ],
            'title' => ['required', 'string', 'min:5', 'max:100'],
            'description' => ['required', 'string', 'min:15', 'max:2000'],
            'price_dollars' => ['required', 'integer', 'min:5', 'max:50000'],
            'delivery_days' => ['required', 'integer', 'min:1', 'max:90'],
            'revisions' => ['nullable', 'integer', 'min:0', 'max:20'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);

        $buyerId = $conversation->otherParticipantId($seller->id);
        $title = trim((string) $data['title']);
        $description = trim((string) $data['description']);
        $scan = $scanner->scan("{$title}\n{$description}");
        $expiresAt = ! empty($data['expires_in_days'])
            ? CarbonImmutable::now()->addDays((int) $data['expires_in_days'])
            : CarbonImmutable::now()->addDays(7);

        /** @var array{offer: CustomOffer, message: Message} $result */
        $result = DB::transaction(function () use ($conversation, $seller, $buyerId, $data, $title, $description, $expiresAt, $scan) {
            /** @var CustomOffer $offer */
            $offer = CustomOffer::query()->create([
                'conversation_id' => $conversation->id,
                'seller_id' => $seller->id,
                'buyer_id' => $buyerId,
                'gig_id' => (int) $data['gig_id'],
                'title' => $title,
                'description' => $description,
                'price_cents' => (int) $data['price_dollars'] * 100,
                'delivery_days' => (int) $data['delivery_days'],
                'revisions' => isset($data['revisions']) ? (int) $data['revisions'] : null,
                'expires_at' => $expiresAt,
                'status' => CustomOfferStatus::Pending,
            ]);

            /** @var Message $msg */
            $msg = Message::query()->create([
                'conversation_id' => $conversation->id,
                'sender_id' => $seller->id,
                'type' => MessageType::CustomOffer,
                'body' => $description,
                'custom_offer_id' => $offer->id,
                'is_flagged' => $scan['is_flagged'],
                'flag_reasons' => $scan['reasons'] !== [] ? $scan['reasons'] : null,
            ]);

            $conversation->forceFill([
                'last_message_id' => $msg->id,
                'last_message_at' => $msg->created_at ?? CarbonImmutable::now(),
            ])->save();

            return ['offer' => $offer, 'message' => $msg];
        });

        MessageSent::dispatch($conversation->id, $result['message']->id, $seller->id, MessageType::CustomOffer->value);

        $buyer = User::query()->find($buyerId);
        $buyer?->notify(new MarketplaceAlert(
            category: 'offers',
            title: "Custom Offer from {$seller->name}",
            body: "\"{$title}\" — \${$data['price_dollars']} ({$data['delivery_days']}d delivery).",
            actionUrl: route('inbox.show', $conversation, absolute: false),
            actionLabel: 'Review Offer',
            meta: ['conversation_id' => $conversation->id, 'custom_offer_id' => $result['offer']->id],
        ));

        return back()->with('success', __('Custom offer sent to buyer.'));
    }

    public function accept(
        Request $request,
        CustomOffer $offer,
        AcceptCustomOfferAction $action,
    ): HttpResponse|RedirectResponse {
        Gate::authorize('accept', $offer);

        $data = $request->validate([
            'gateway' => ['nullable', Rule::in(['sandbox', 'stripe'])],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();

        $result = $action->execute(
            offer: $offer,
            buyer: $buyer,
            preferredGateway: isset($data['gateway']) ? (string) $data['gateway'] : null,
        );

        /** @var string $redirectUrl */
        $redirectUrl = $result['redirect_url'];

        if (str_starts_with($redirectUrl, 'http') && ! str_starts_with($redirectUrl, url('/'))) {
            return Inertia::location($redirectUrl);
        }

        return redirect()->route('orders.pay', $result['order'])->with('success', __('Custom offer accepted! Confirm escrow payment to begin.'));
    }

    public function decline(Request $request, CustomOffer $offer): RedirectResponse
    {
        Gate::authorize('decline', $offer);

        if ($offer->status !== CustomOfferStatus::Pending) {
            return back()->with('error', __('This offer is no longer pending.'));
        }

        /** @var User $buyer */
        $buyer = $request->user();

        DB::transaction(function () use ($offer, $buyer) {
            $offer->forceFill([
                'status' => CustomOfferStatus::Declined,
                'responded_at' => CarbonImmutable::now(),
            ])->save();

            /** @var Message $msg */
            $msg = Message::query()->create([
                'conversation_id' => $offer->conversation_id,
                'sender_id' => $buyer->id,
                'type' => MessageType::System,
                'body' => "Declined custom offer \"{$offer->title}\".",
                'custom_offer_id' => $offer->id,
            ]);

            Conversation::query()->whereKey($offer->conversation_id)->update([
                'last_message_id' => $msg->id,
                'last_message_at' => $msg->created_at ?? CarbonImmutable::now(),
            ]);
        });

        return back()->with('success', __('Custom offer declined.'));
    }

    public function withdraw(Request $request, CustomOffer $offer): RedirectResponse
    {
        Gate::authorize('withdraw', $offer);

        if ($offer->status !== CustomOfferStatus::Pending) {
            return back()->with('error', __('Only pending offers can be withdrawn.'));
        }

        $offer->forceFill([
            'status' => CustomOfferStatus::Withdrawn,
            'responded_at' => CarbonImmutable::now(),
        ])->save();

        return back()->with('success', __('Custom offer withdrawn.'));
    }
}
