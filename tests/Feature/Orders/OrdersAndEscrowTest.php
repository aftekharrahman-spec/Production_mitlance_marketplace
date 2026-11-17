<?php

use App\Actions\Orders\CaptureOrderPaymentAction;
use App\Enums\GigExtraType;
use App\Enums\GigPackageTier;
use App\Enums\GigRequirementType;
use App\Enums\LedgerDirection;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigExtra;
use App\Models\GigPackage;
use App\Models\GigRequirement;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\EscrowLedgerService;
use App\Services\OrderFeeCalculator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Helper to create a seller + active gig with package, extra, and optional intake requirement.
 *
 * @return array{seller: User, buyer: User, gig: Gig, extra: GigExtra, requirement: GigRequirement}
 */
function setupOrderScenario(bool $withRequirements = true, int $basicPriceCents = 5000, ?int $revisionsAllowed = 1): array
{
    $cat = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $cat->id)->where('level', 2)->firstOrFail();

    $seller = User::factory()->seller()->create(['username' => 'order_seller_'.fake()->unique()->numberBetween(100, 9999)]);
    SellerProfile::query()->create([
        'user_id' => $seller->id,
        'display_name' => $seller->name,
        'tagline' => 'Verified specialist',
        'onboarding_step' => 4,
    ])->forceFill(['onboarding_completed_at' => now()])->save();

    $buyer = User::factory()->buyer()->create(['username' => 'order_buyer_'.fake()->unique()->numberBetween(100, 9999)]);

    $gig = Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $cat->id,
        'subcategory_id' => $sub->id,
        'title' => 'I will engineer a full-stack Laravel checkout',
        'min_price_cents' => $basicPriceCents,
    ]);

    GigPackage::query()->create([
        'gig_id' => $gig->id,
        'tier' => GigPackageTier::Basic,
        'name' => 'Basic',
        'description' => 'Core delivery',
        'delivery_days' => 3,
        'revisions' => $revisionsAllowed,
        'price_cents' => $basicPriceCents,
        'features' => ['source_code' => true],
        'is_active' => true,
    ]);

    $extra = GigExtra::query()->create([
        'gig_id' => $gig->id,
        'type' => GigExtraType::ExtraFastDelivery,
        'package_tier' => null,
        'title' => 'Priority Express',
        'description' => 'Faster turnaround',
        'price_cents' => 2000,
        'extra_days' => 1,
        'is_enabled' => true,
    ]);

    $requirement = GigRequirement::query()->create([
        'gig_id' => $gig->id,
        'question' => 'Share your repository link or project brief',
        'type' => GigRequirementType::FreeText,
        'is_required' => true,
        'sort_order' => 0,
    ]);

    if (! $withRequirements) {
        $requirement->delete();
    }

    return compact('seller', 'buyer', 'gig', 'extra', 'requirement');
}

test('fee calculator computes deterministic integer minor units with small order fee threshold', function () {
    $calc = app(OrderFeeCalculator::class);

    // $50 + $20 = $70 (< $100 threshold): 5% = $3.50 + $2.00 = $5.50 buyer fee; 20% seller commission = $14.00
    $small = $calc->calculate(5000, 2000, 3, 1);
    expect($small)->toMatchArray([
        'unit_price_cents' => 5000,
        'extras_cents' => 2000,
        'subtotal_cents' => 7000,
        'buyer_fee_cents' => 550,
        'seller_commission_cents' => 1400,
        'seller_net_cents' => 5600,
        'total_cents' => 7550,
        'delivery_days' => 4,
    ]);

    // $120 (>= $100 threshold): no $2 flat fee -> 5% = $6.00 buyer fee
    $large = $calc->calculate(12000, 0, 5);
    expect($large['buyer_fee_cents'])->toBe(600)
        ->and($large['total_cents'])->toBe(12600);
});

test('checkout enforces authorization, prevents self purchase, and freezes price snapshot on existing order', function () {
    $ctx = setupOrderScenario();
    $staff = User::factory()->staff(Role::Admin)->create();

    // Staff blocked by EnsureMarketplaceMember
    $this->actingAs($staff)->get('/orders')->assertRedirect('/admin');
    $this->actingAs($staff)->post('/orders', [
        'gig_id' => $ctx['gig']->id,
        'tier' => 'basic',
    ])->assertRedirect('/admin');

    // Seller cannot inspect checkout or buy own gig
    $this->actingAs($ctx['seller'])
        ->get("/gigs/@{$ctx['seller']->username}/{$ctx['gig']->slug}/checkout")
        ->assertRedirect();

    $this->actingAs($ctx['seller'])
        ->post('/orders', [
            'gig_id' => $ctx['gig']->id,
            'tier' => 'basic',
        ])
        ->assertSessionHasErrors('gig');

    // Buyer creates order with Basic ($50) + Priority Extra ($20)
    $this->actingAs($ctx['buyer'])
        ->post('/orders', [
            'gig_id' => $ctx['gig']->id,
            'tier' => 'basic',
            'extra_ids' => [$ctx['extra']->id],
            'gateway' => 'sandbox',
        ])
        ->assertRedirect();

    $order = Order::query()->firstOrFail();
    expect($order->subtotal_cents)->toBe(7000)
        ->and($order->buyer_fee_cents)->toBe(550)
        ->and($order->total_cents)->toBe(7550)
        ->and($order->status)->toBe(OrderStatus::PendingPayment);

    // Seller edits gig price & title later -> existing order retains original snapshot!
    $ctx['gig']->update(['title' => 'I will charge triple price now']);
    $ctx['gig']->packages()->where('tier', 'basic')->update(['price_cents' => 25000]);

    $freshOrder = $order->fresh();
    expect($freshOrder->gig_title)->toBe('I will engineer a full-stack Laravel checkout')
        ->and($freshOrder->unit_price_cents)->toBe(5000)
        ->and($freshOrder->total_cents)->toBe(7550);
});

test('stripe webhook verifies hmac signature and captures escrow idempotently', function () {
    $ctx = setupOrderScenario(withRequirements: false);
    config()->set('services.stripe.webhook_secret', 'whsec_test_secret_123');

    $this->actingAs($ctx['buyer'])
        ->post('/orders', [
            'gig_id' => $ctx['gig']->id,
            'tier' => 'basic',
            'gateway' => 'sandbox',
        ]);

    $order = Order::query()->firstOrFail();
    $payment = $order->latestPayment()->firstOrFail();

    $payload = json_encode([
        'id' => 'evt_test_1',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_live_test_1',
                'payment_intent' => 'pi_live_987654',
                'client_reference_id' => (string) $order->id,
                'metadata' => [
                    'order_id' => (string) $order->id,
                    'payment_id' => (string) $payment->id,
                ],
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $timestamp = time();
    $sig = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test_secret_123');

    // Invalid signature rejected with 400
    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=deadbeef",
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertStatus(400);

    expect($order->fresh()->status)->toBe(OrderStatus::PendingPayment);

    // Valid signature advances order directly to in_progress (no requirements)
    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$sig}",
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertOk()->assertJson(['received' => true]);

    expect($order->fresh()->status)->toBe(OrderStatus::InProgress)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and(LedgerEntry::query()->where('order_id', $order->id)->count())->toBe(2);

    // Duplicate webhook delivery must be idempotent (still only 2 ledger rows, never duplicated)
    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$sig}",
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertOk();

    app(CaptureOrderPaymentAction::class)->execute($order->fresh(), $payment->fresh(), 'pi_live_987654');
    expect(LedgerEntry::query()->where('order_id', $order->id)->count())->toBe(2);
});

test('full end-to-end sandbox order lifecycle, private deliverables, revisions, completion, and double-entry ledger balance', function () {
    Storage::fake('local');
    $ctx = setupOrderScenario(withRequirements: true, basicPriceCents: 5000, revisionsAllowed: 1);
    $intruder = User::factory()->buyer()->create();

    // 1. Create order + confirm Sandbox payment
    $this->actingAs($ctx['buyer'])
        ->post('/orders', [
            'gig_id' => $ctx['gig']->id,
            'tier' => 'basic',
            'extra_ids' => [$ctx['extra']->id],
            'gateway' => 'sandbox',
        ]);

    $order = Order::query()->firstOrFail();

    $this->actingAs($ctx['buyer'])
        ->post("/orders/{$order->id}/pay/sandbox")
        ->assertRedirect("/orders/{$order->id}");

    expect($order->fresh()->status)->toBe(OrderStatus::RequirementsPending);

    // Ledger now holds $75.50 in escrow
    $ledger = app(EscrowLedgerService::class);
    expect($ledger->platformSummary()['escrow_held_cents'])->toBe(7550);

    // 2. Submit requirements
    $this->actingAs($ctx['buyer'])
        ->post("/orders/{$order->id}/requirements", [
            'answers' => [
                $ctx['requirement']->id => [
                    'text' => 'Please build cleanly with REST documentation.',
                ],
            ],
        ])
        ->assertRedirect("/orders/{$order->id}");

    expect($order->fresh()->status)->toBe(OrderStatus::InProgress)
        ->and($order->fresh()->due_at)->not->toBeNull()
        ->and($ctx['gig']->fresh()->orders_count)->toBe(1);

    // 3. Seller delivers v1 with private attachment
    $deliverable = UploadedFile::fake()->create('release-v1.zip', 120, 'application/zip');
    $this->actingAs($ctx['seller'])
        ->post("/orders/{$order->id}/deliver", [
            'message' => 'Delivered version 1 with complete test coverage and documentation.',
            'files' => [$deliverable],
        ])
        ->assertRedirect("/orders/{$order->id}");

    $order->refresh();
    $deliveryV1 = $order->deliveries()->firstOrFail();
    expect($order->status)->toBe(OrderStatus::Delivered)
        ->and($deliveryV1->version)->toBe(1)
        ->and($order->auto_complete_at)->not->toBeNull();

    // Private file security: intruder gets 403, buyer gets 200 download
    $this->actingAs($intruder)
        ->get("/orders/{$order->id}/deliveries/{$deliveryV1->id}/files/0")
        ->assertForbidden();

    $this->actingAs($ctx['buyer'])
        ->get("/orders/{$order->id}/deliveries/{$deliveryV1->id}/files/0")
        ->assertOk();

    // 4. Buyer requests Revision #1
    $this->actingAs($ctx['buyer'])
        ->post("/orders/{$order->id}/revisions", [
            'reason' => 'Please add OpenAPI export examples in README.',
        ])
        ->assertRedirect("/orders/{$order->id}");

    expect($order->fresh()->status)->toBe(OrderStatus::RevisionRequested)
        ->and($order->fresh()->revisions_used)->toBe(1);

    // 5. Seller submits Delivery v2
    $this->actingAs($ctx['seller'])
        ->post("/orders/{$order->id}/deliver", [
            'message' => 'Added requested OpenAPI examples and updated README clearly.',
        ])
        ->assertRedirect("/orders/{$order->id}");

    expect($order->fresh()->status)->toBe(OrderStatus::Delivered);

    // Revision limit enforcement (only 1 allowed -> second request forbidden/fails validation)
    $this->actingAs($ctx['buyer'])
        ->post("/orders/{$order->id}/revisions", [
            'reason' => 'Attempting to request a second revision past limit.',
        ])
        ->assertSessionHasErrors('revision');

    // 6. Buyer accepts Delivery v2 -> Order completed, escrow released!
    $this->actingAs($ctx['buyer'])
        ->post("/orders/{$order->id}/accept")
        ->assertRedirect("/orders/{$order->id}");

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Completed)
        ->and($ctx['seller']->sellerProfile->fresh()->completed_orders_count)->toBe(1);

    // Escrow held drops back to 0; Platform Revenue = buyer_fee (550) + seller_commission (1400) = 1950; Seller pending clearance = 5600
    $platform = $ledger->platformSummary();
    $sellerBalances = $ledger->sellerBalances($ctx['seller']->id);
    expect($platform['escrow_held_cents'])->toBe(0)
        ->and($platform['revenue_cents'])->toBe(1950)
        ->and($platform['gross_volume_cents'])->toBe(7550)
        ->and($sellerBalances['pending_clearance_cents'])->toBe(5600)
        ->and($sellerBalances['lifetime_net_cents'])->toBe(5600);

    // Global Double-Entry Invariant: every transaction_group and whole ledger balances to zero
    $totalDebits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Debit->value)->sum('amount_cents');
    $totalCredits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Credit->value)->sum('amount_cents');
    expect($totalDebits)->toBe($totalCredits)->and($totalDebits)->toBe(15100);

    // Admin Finance console renders ledger entries cleanly
    $admin = User::factory()->staff(Role::Admin)->create();
    $this->actingAs($admin)
        ->get('/admin/transactions')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/transactions/index')
            ->where('summary.revenue_cents', 1950)
            ->where('summary.escrow_held_cents', 0)
        );
});

test('deadline extension request and mutual cancellation refund escrow properly', function () {
    $ctx = setupOrderScenario(withRequirements: false);

    $this->actingAs($ctx['buyer'])->post('/orders', [
        'gig_id' => $ctx['gig']->id,
        'tier' => 'basic',
        'gateway' => 'sandbox',
    ]);
    $order = Order::query()->firstOrFail();
    $this->actingAs($ctx['buyer'])->post("/orders/{$order->id}/pay/sandbox");

    $originalDue = $order->fresh()->due_at;

    // Seller requests +2 day extension -> Buyer accepts
    $this->actingAs($ctx['seller'])->post("/orders/{$order->id}/extensions", [
        'extra_days' => 2,
        'reason' => 'Adding comprehensive integration test suite for delivery.',
    ]);
    $ext = $order->extensionRequests()->firstOrFail();

    $this->actingAs($ctx['buyer'])->post("/orders/{$order->id}/extensions/{$ext->id}/respond", [
        'decision' => 'accept',
    ]);

    expect($order->fresh()->extra_days)->toBe(2)
        ->and($order->fresh()->due_at->greaterThan($originalDue))->toBeTrue();

    // Seller requests mutual cancellation -> Buyer accepts -> Full escrow refund!
    $this->actingAs($ctx['seller'])->post("/orders/{$order->id}/cancellations", [
        'reason' => 'Scope changed significantly; both parties agreed to cancel.',
    ]);
    $cancel = $order->cancellationRequests()->firstOrFail();

    $this->actingAs($ctx['buyer'])->post("/orders/{$order->id}/cancellations/{$cancel->id}/respond", [
        'decision' => 'accept',
    ]);

    $order->refresh();
    $ledger = app(EscrowLedgerService::class);
    $platform = $ledger->platformSummary();

    expect($order->status)->toBe(OrderStatus::Cancelled)
        ->and($order->latestPayment->status)->toBe(PaymentStatus::Refunded)
        ->and($platform['escrow_held_cents'])->toBe(0)
        ->and($platform['refunded_cents'])->toBe($order->total_cents);
});

test('orders auto-complete command completes overdue delivered orders and leaves recent deliveries intact', function () {
    $ctx1 = setupOrderScenario(withRequirements: false);
    $ctx2 = setupOrderScenario(withRequirements: false);

    foreach ([$ctx1, $ctx2] as $c) {
        $this->actingAs($c['buyer'])->post('/orders', [
            'gig_id' => $c['gig']->id,
            'tier' => 'basic',
            'gateway' => 'sandbox',
        ]);
        $ord = Order::query()->where('gig_id', $c['gig']->id)->firstOrFail();
        $this->actingAs($c['buyer'])->post("/orders/{$ord->id}/pay/sandbox");
        $this->actingAs($c['seller'])->post("/orders/{$ord->id}/deliver", [
            'message' => 'Completed full delivery package with source repository.',
        ]);
    }

    $dueOrder = Order::query()->where('gig_id', $ctx1['gig']->id)->firstOrFail();
    $recentOrder = Order::query()->where('gig_id', $ctx2['gig']->id)->firstOrFail();

    $dueOrder->forceFill(['auto_complete_at' => now()->subMinute()])->save();
    $recentOrder->forceFill(['auto_complete_at' => now()->addDays(2)])->save();

    $this->artisan('orders:auto-complete')->assertSuccessful();

    expect($dueOrder->fresh()->status)->toBe(OrderStatus::Completed)
        ->and($recentOrder->fresh()->status)->toBe(OrderStatus::Delivered);
});
