<?php

use App\Enums\CustomOfferStatus;
use App\Enums\GigPackageTier;
use App\Enums\MessageType;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Events\MessageSent;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\CustomOffer;
use App\Models\Gig;
use App\Models\GigPackage;
use App\Models\Message;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Helper to create a seller (with an active Gig) and a buyer.
 *
 * @return array{seller: User, buyer: User, gig: Gig}
 */
function setupInboxPair(): array
{
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    $seller = User::factory()->seller()->create([
        'username' => 'chat_seller_'.fake()->unique()->numberBetween(100, 9999),
    ]);
    SellerProfile::query()->create([
        'user_id' => $seller->id,
        'display_name' => $seller->name,
        'tagline' => 'Marketplace specialist',
        'onboarding_step' => 4,
    ])->forceFill(['onboarding_completed_at' => now()])->save();

    $buyer = User::factory()->buyer()->create([
        'username' => 'chat_buyer_'.fake()->unique()->numberBetween(100, 9999),
    ]);

    $gig = Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $cat->id,
        'subcategory_id' => $sub->id,
        'title' => 'I will design a high-converting mobile UI kit',
        'min_price_cents' => 8000,
    ]);

    GigPackage::query()->create([
        'gig_id' => $gig->id,
        'tier' => GigPackageTier::Basic,
        'name' => 'Basic',
        'description' => 'Core deliverable',
        'delivery_days' => 4,
        'revisions' => 2,
        'price_cents' => 8000,
        'is_active' => true,
    ]);

    return compact('seller', 'buyer', 'gig');
}

test('canonical 1:1 conversation deduplicates pairs, enforces access control, streams private attachments, and tracks read receipts', function () {
    Storage::fake('local');
    Event::fake([MessageSent::class]);

    $ctx = setupInboxPair();
    $intruder = User::factory()->buyer()->create();
    $staff = User::factory()->staff(Role::Admin)->create();

    // Staff cannot access member inbox
    $this->actingAs($staff)->get('/inbox')->assertRedirect('/admin');

    // Buyer initiates conversation with Seller
    $this->actingAs($ctx['buyer'])
        ->post('/inbox/start', ['username' => $ctx['seller']->username, 'gig_id' => $ctx['gig']->id])
        ->assertRedirect();

    $conv = Conversation::query()->firstOrFail();

    // Seller initiating reverse conversation reuses SAME canonical thread!
    $this->actingAs($ctx['seller'])
        ->post('/inbox/start', ['recipient_id' => $ctx['buyer']->id])
        ->assertRedirect("/inbox/{$conv->id}");

    expect(Conversation::query()->count())->toBe(1);

    // Intruder cannot read, poll, or post in the conversation
    $this->actingAs($intruder)->get("/inbox/{$conv->id}")->assertForbidden();
    $this->actingAs($intruder)->get("/inbox/{$conv->id}/poll")->assertForbidden();
    $this->actingAs($intruder)->post("/inbox/{$conv->id}/messages", ['body' => 'Hello intruder'])->assertForbidden();

    // Buyer sends message with private attachment
    $specFile = UploadedFile::fake()->create('project-brief.pdf', 150, 'application/pdf');
    $this->actingAs($ctx['buyer'])
        ->postJson("/inbox/{$conv->id}/messages", [
            'body' => 'Hi! Attaching our design specs for your review.',
            'attachments' => [$specFile],
        ])
        ->assertCreated();

    Event::assertDispatched(MessageSent::class);
    $message = Message::query()->firstOrFail();
    expect($message->is_flagged)->toBeFalse();

    // Seller sees unread_messages = 1 before reading
    expect($ctx['seller']->unreadMessagesCount())->toBe(1);

    // Intruder cannot download attachment; Seller downloads cleanly
    $this->actingAs($intruder)->get("/inbox/{$conv->id}/messages/{$message->id}/attachments/0")->assertForbidden();
    $this->actingAs($ctx['seller'])->get("/inbox/{$conv->id}/messages/{$message->id}/attachments/0")->assertOk();

    // Seller polls thread -> receives message and marks read automatically!
    $this->actingAs($ctx['seller'])
        ->getJson("/inbox/{$conv->id}/poll?after_id=0")
        ->assertOk()
        ->assertJsonCount(1, 'messages');

    expect($ctx['seller']->unreadMessagesCount())->toBe(0);

    // Buyer polling now sees counterparty_read_message_id === $message->id
    $this->actingAs($ctx['buyer'])
        ->getJson("/inbox/{$conv->id}/poll?after_id={$message->id}")
        ->assertOk()
        ->assertJson(['counterparty_read_message_id' => $message->id]);
});

test('anti-circumvention scanner flags contact info and payment terms for admin moderation review', function () {
    $ctx = setupInboxPair();
    $admin = User::factory()->staff(Role::Admin)->create();

    $conv = Conversation::forPair($ctx['buyer']->id, $ctx['seller']->id, $ctx['gig']->id);

    $this->actingAs($ctx['buyer'])
        ->post("/inbox/{$conv->id}/messages", [
            'body' => 'Email me at client@external-domain.com or message on WhatsApp so we can pay via PayPal directly.',
        ])
        ->assertRedirect();

    $flagged = Message::query()->firstOrFail();
    expect($flagged->is_flagged)->toBeTrue()
        ->and($flagged->flag_reasons)->toContain('Email address shared', 'External messaging app mentioned', 'Off-platform payment term detected');

    // Admin sees flagged message and sends safety warning
    $this->actingAs($admin)
        ->get('/admin/messages/flagged')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/messages/flagged')
            ->where('pendingCount', 1)
            ->has('messages', 1)
        );

    $this->actingAs($admin)
        ->post("/admin/messages/{$flagged->id}/resolve", ['resolution' => 'warned'])
        ->assertRedirect();

    expect($flagged->fresh()->flag_resolution)->toBe('warned')
        ->and($flagged->fresh()->flagged_reviewed_by)->toBe($admin->id)
        ->and($ctx['buyer']->unreadNotifications()->count())->toBe(1);
});

test('custom offer flow lets seller propose custom scope and converts buyer acceptance directly into phase 3 escrow order', function () {
    $ctx = setupInboxPair();
    $conv = Conversation::forPair($ctx['buyer']->id, $ctx['seller']->id, $ctx['gig']->id);

    // Buyer cannot send custom offer
    $this->actingAs($ctx['buyer'])
        ->post("/inbox/{$conv->id}/offers", [
            'gig_id' => $ctx['gig']->id,
            'title' => 'Unauthorized buyer offer',
            'description' => 'Should be forbidden cleanly.',
            'price_dollars' => 100,
            'delivery_days' => 3,
        ])
        ->assertForbidden();

    // Seller creates $120 custom offer for 4 days
    $this->actingAs($ctx['seller'])
        ->post("/inbox/{$conv->id}/offers", [
            'gig_id' => $ctx['gig']->id,
            'title' => 'Custom Mobile Design System & Interactive Prototype',
            'description' => 'Includes 12 responsive Figma screens and design tokens.',
            'price_dollars' => 120,
            'delivery_days' => 4,
            'revisions' => 3,
            'expires_in_days' => 5,
        ])
        ->assertRedirect();

    $offer = CustomOffer::query()->firstOrFail();
    $offerMsg = Message::query()->where('type', MessageType::CustomOffer->value)->firstOrFail();
    expect($offer->price_cents)->toBe(12000)
        ->and($offerMsg->custom_offer_id)->toBe($offer->id)
        ->and($ctx['buyer']->unreadNotifications()->count())->toBe(1);

    // Buyer accepts offer -> creates Order # with 5% buyer fee ($6.00) -> $126.00 total -> redirects to escrow pay
    $this->actingAs($ctx['buyer'])
        ->post("/custom-offers/{$offer->id}/accept")
        ->assertRedirect();

    $offer->refresh();
    $order = Order::query()->findOrFail($offer->order_id);

    expect($offer->status)->toBe(CustomOfferStatus::Accepted)
        ->and($order->subtotal_cents)->toBe(12000)
        ->and($order->buyer_fee_cents)->toBe(600)
        ->and($order->total_cents)->toBe(12600)
        ->and($order->status)->toBe(OrderStatus::PendingPayment);

    // Double accept prevented
    $this->actingAs($ctx['buyer'])
        ->post("/custom-offers/{$offer->id}/accept")
        ->assertSessionHasErrors('offer');

    // Complete payment using Phase 3 Sandbox confirmation seamlessly advances to InProgress!
    $this->actingAs($ctx['buyer'])
        ->post("/orders/{$order->id}/pay/sandbox")
        ->assertRedirect("/orders/{$order->id}");

    expect($order->fresh()->status)->toBe(OrderStatus::InProgress);
});

test('custom offer decline, withdraw, and expiry enforce state rules', function () {
    $ctx = setupInboxPair();
    $conv = Conversation::forPair($ctx['buyer']->id, $ctx['seller']->id, $ctx['gig']->id);

    $this->actingAs($ctx['seller'])->post("/inbox/{$conv->id}/offers", [
        'gig_id' => $ctx['gig']->id,
        'title' => 'Expired Prototype Offer',
        'description' => 'Testing expired timestamp enforcement cleanly.',
        'price_dollars' => 50,
        'delivery_days' => 2,
    ]);
    $expiredOffer = CustomOffer::query()->firstOrFail();
    $expiredOffer->forceFill(['expires_at' => now()->subHour()])->save();

    $this->actingAs($ctx['buyer'])
        ->post("/custom-offers/{$expiredOffer->id}/accept")
        ->assertSessionHasErrors('offer');
    expect($expiredOffer->fresh()->status)->toBe(CustomOfferStatus::Expired);

    // Second offer -> seller withdraws cleanly
    $this->actingAs($ctx['seller'])->post("/inbox/{$conv->id}/offers", [
        'gig_id' => $ctx['gig']->id,
        'title' => 'Withdrawn Offer',
        'description' => 'Testing seller withdraw action before acceptance.',
        'price_dollars' => 60,
        'delivery_days' => 3,
    ]);
    $secondOffer = CustomOffer::query()->latest('id')->firstOrFail();
    $this->actingAs($ctx['seller'])->post("/custom-offers/{$secondOffer->id}/withdraw")->assertRedirect();
    expect($secondOffer->fresh()->status)->toBe(CustomOfferStatus::Withdrawn);

    // Third offer -> buyer declines cleanly
    $this->actingAs($ctx['seller'])->post("/inbox/{$conv->id}/offers", [
        'gig_id' => $ctx['gig']->id,
        'title' => 'Declined Offer',
        'description' => 'Testing buyer decline action cleanly.',
        'price_dollars' => 90,
        'delivery_days' => 3,
    ]);
    $thirdOffer = CustomOffer::query()->latest('id')->firstOrFail();
    $this->actingAs($ctx['buyer'])->post("/custom-offers/{$thirdOffer->id}/decline")->assertRedirect();
    expect($thirdOffer->fresh()->status)->toBe(CustomOfferStatus::Declined);
});

test('notification preferences control channels and header summary marks alerts read', function () {
    $user = User::factory()->buyer()->create();

    $this->actingAs($user)
        ->get('/settings/notifications')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/notifications'));

    $this->actingAs($user)
        ->put('/settings/notifications', [
            'in_app_messages' => true,
            'email_messages' => false,
            'in_app_orders' => true,
            'email_orders' => true,
            'in_app_offers' => false,
            'email_offers' => false,
        ])
        ->assertRedirect();

    Notification::fake();

    $user->refresh();
    $user->notify(new MarketplaceAlert(
        category: 'messages',
        title: 'Channel preference check',
        body: 'In-app enabled, email disabled.',
        actionUrl: '/inbox',
    ));

    Notification::assertSentTo($user, MarketplaceAlert::class, function (MarketplaceAlert $n, array $channels) {
        return $channels === ['database'];
    });
});

test('notification header summary lists database alerts and marks individual or all alerts read', function () {
    $user = User::factory()->buyer()->create();

    $user->notifyNow(new MarketplaceAlert(
        category: 'orders',
        title: 'Order Update',
        body: 'Your order is ready.',
        actionUrl: '/orders',
    ), ['database']);

    $this->actingAs($user)
        ->getJson('/notifications/summary')
        ->assertOk()
        ->assertJson(['unread_notifications' => 1]);

    $notif = $user->notifications()->firstOrFail();
    $this->actingAs($user)
        ->postJson("/notifications/{$notif->id}/read")
        ->assertOk()
        ->assertJson(['unread_notifications' => 0]);

    $user->notifyNow(new MarketplaceAlert(
        category: 'messages',
        title: 'New Ping',
        body: 'Unread ping.',
        actionUrl: '/inbox',
    ), ['database']);

    $this->actingAs($user)
        ->postJson('/notifications/read-all')
        ->assertOk()
        ->assertJson(['unread_notifications' => 0]);
});
