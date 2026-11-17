<?php

use App\Actions\Orders\CaptureOrderPaymentAction;
use App\Actions\Orders\CompleteOrderAction;
use App\Enums\ContractStatus;
use App\Enums\DisputeStatus;
use App\Enums\GigPackageTier;
use App\Enums\InvoiceStatus;
use App\Enums\JobContractType;
use App\Enums\LedgerDirection;
use App\Enums\MilestoneStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\SellerLevel;
use App\Models\Category;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\Dispute;
use App\Models\Gig;
use App\Models\GigPackage;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Review;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\EscrowLedgerService;
use App\Services\OrderFeeCalculator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array{buyer: User, seller: User, otherUser: User, support: User, admin: User, gig: Gig}
 */
function setupTrustActors(): array
{
    $category = Category::query()->where('level', 1)->firstOrFail();

    $buyer = User::factory()->buyer()->create([
        'username' => 't_buyer_'.fake()->unique()->numberBetween(100, 9999),
        'country_code' => 'US',
    ]);

    $seller = User::factory()->seller()->create([
        'username' => 't_seller_'.fake()->unique()->numberBetween(100, 9999),
        'country_code' => 'GB',
    ]);
    SellerProfile::query()->create([
        'user_id' => $seller->id,
        'display_name' => $seller->name,
        'tagline' => 'Verified marketplace specialist',
        'onboarding_step' => 4,
    ])->forceFill(['onboarding_completed_at' => now()])->save();

    $otherUser = User::factory()->buyer()->create([
        'username' => 't_other_'.fake()->unique()->numberBetween(100, 9999),
    ]);

    $support = User::factory()->create([
        'username' => 't_support_'.fake()->unique()->numberBetween(100, 9999),
        'is_staff' => true,
    ]);
    $support->assignRole(Role::Support->value);

    $admin = User::factory()->create([
        'username' => 't_admin_'.fake()->unique()->numberBetween(100, 9999),
        'is_staff' => true,
    ]);
    $admin->assignRole(Role::Admin->value);

    $gig = Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $category->id,
        'title' => 'I will build automated QA and escrow pipelines',
        'min_price_cents' => 10000,
    ]);

    GigPackage::query()->create([
        'gig_id' => $gig->id,
        'tier' => GigPackageTier::Basic,
        'name' => 'Basic',
        'description' => 'Core deliverable package',
        'delivery_days' => 5,
        'revisions' => 2,
        'price_cents' => 10000,
        'features' => ['source_code' => true],
        'is_active' => true,
    ]);

    return compact('buyer', 'seller', 'otherUser', 'support', 'admin', 'gig');
}

function createOrderAtStatus(
    User $buyer,
    User $seller,
    Gig $gig,
    OrderStatus $targetStatus,
    int $subtotalCents = 10000,
): Order {
    /** @var OrderFeeCalculator $calc */
    $calc = app(OrderFeeCalculator::class);
    $fees = $calc->calculate($subtotalCents, 0, 5);

    /** @var Order $order */
    $order = Order::query()->create([
        'order_number' => Order::generateOrderNumber(),
        'gig_id' => $gig->id,
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'gig_title' => $gig->title,
        'package_tier' => GigPackageTier::Basic,
        'package_name' => 'Basic',
        'package_description' => 'Core deliverable package',
        'delivery_days' => 5,
        'revisions_allowed' => 2,
        'unit_price_cents' => $subtotalCents,
        'extras_cents' => 0,
        'subtotal_cents' => $fees['subtotal_cents'],
        'buyer_fee_cents' => $fees['buyer_fee_cents'],
        'seller_commission_cents' => $fees['seller_commission_cents'],
        'seller_net_cents' => $fees['seller_net_cents'],
        'total_cents' => $fees['total_cents'],
        'currency' => 'USD',
        'status' => OrderStatus::PendingPayment,
    ]);

    /** @var Payment $payment */
    $payment = Payment::query()->create([
        'order_id' => $order->id,
        'purpose' => 'order',
        'buyer_id' => $buyer->id,
        'gateway' => 'sandbox',
        'idempotency_key' => 'trust_ord_'.$order->id.'_'.Str::uuid()->toString(),
        'amount_cents' => $fees['total_cents'],
        'currency' => 'USD',
        'status' => PaymentStatus::Pending,
    ]);

    $order = app(CaptureOrderPaymentAction::class)->execute($order, $payment, 'pi_trust_'.Str::random(12));

    if ($targetStatus === OrderStatus::Delivered) {
        $order->forceFill([
            'status' => OrderStatus::Delivered,
            'due_at' => now()->addDays(2),
            'delivered_at' => now(),
            'auto_complete_at' => now()->addDays(3),
        ])->save();
    } elseif ($targetStatus === OrderStatus::Completed) {
        $order->forceFill([
            'status' => OrderStatus::Delivered,
            'due_at' => now()->addDays(2),
            'delivered_at' => now(),
        ])->save();

        $order = app(CompleteOrderAction::class)->execute($order, $buyer->id);
    }

    return $order->fresh() ?? $order;
}

function assertPhase7LedgerZeroSum(): void
{
    $debits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Debit->value)->sum('amount_cents');
    $credits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Credit->value)->sum('amount_cents');

    expect($debits)->toBe($credits)->and($debits)->toBeGreaterThan(0);
}

it('supports two-way order and contract reviews with public replies and live public profile sync', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'gig' => $gig] = setupTrustActors();

    $activeOrder = createOrderAtStatus($buyer, $seller, $gig, OrderStatus::InProgress);

    // Active incomplete order cannot be reviewed
    $this->actingAs($buyer)->post(route('orders.reviews.store', $activeOrder->id), [
        'rating_communication' => 5,
        'rating_quality' => 5,
        'rating_value' => 5,
        'comment' => 'Too early review attempt on active order.',
    ])->assertSessionHasErrors('review');

    $completedOrder = createOrderAtStatus($buyer, $seller, $gig, OrderStatus::Completed);

    // Buyer reviews seller -> updates SellerProfile rating_avg and reviews_count
    $this->actingAs($buyer)->post(route('orders.reviews.store', $completedOrder->id), [
        'rating_communication' => 5,
        'rating_quality' => 4,
        'rating_value' => 5,
        'comment' => 'Outstanding engineering discipline, clean code, and fast communication throughout.',
    ])->assertSessionHasNoErrors()->assertRedirect();

    // Duplicate buyer review rejected cleanly
    $this->actingAs($buyer)->post(route('orders.reviews.store', $completedOrder->id), [
        'rating_communication' => 5,
        'rating_quality' => 5,
        'rating_value' => 5,
        'comment' => 'Trying to double-submit a review on the same order.',
    ])->assertSessionHasErrors('review');

    // Seller leaves reciprocal review on buyer
    $this->actingAs($seller)->post(route('orders.reviews.store', $completedOrder->id), [
        'rating_communication' => 5,
        'rating_quality' => 5,
        'rating_value' => 5,
        'comment' => 'Crystal clear specifications and prompt milestone feedback!',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $sellerReview = Review::query()->where('order_id', $completedOrder->id)->where('reviewer_role', 'buyer')->firstOrFail();
    expect($sellerReview->overall_rating)->toBe(4.67);

    /** @var SellerProfile $profile */
    $profile = $seller->sellerProfile()->firstOrFail();
    expect($profile->reviews_count)->toBe(1);
    expect($profile->rating_avg)->toBe(4.67);

    // Buyer cannot reply to seller review; Seller posts one-time public reply
    $this->actingAs($buyer)->post(route('reviews.reply', $sellerReview->id), [
        'reply' => 'Unauthorized reply attempt.',
    ])->assertForbidden();

    $this->actingAs($seller)->post(route('reviews.reply', $sellerReview->id), [
        'reply' => 'Thank you! Looking forward to collaborating on future releases.',
    ])->assertSessionHasNoErrors()->assertRedirect();

    // Second reply attempt blocked by policy
    $this->actingAs($seller)->post(route('reviews.reply', $sellerReview->id), [
        'reply' => 'Duplicate reply attempt.',
    ])->assertForbidden();

    // Completed contract supports two-way review too
    $contract = Contract::query()->create([
        'contract_number' => Contract::generateContractNumber(),
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'title' => 'Completed Architecture Retainer',
        'contract_type' => JobContractType::Fixed,
        'agreed_amount_cents' => 20000,
        'status' => ContractStatus::Completed,
        'started_at' => now()->subWeek(),
        'completed_at' => now(),
    ]);

    $this->actingAs($buyer)->post(route('contracts.reviews.store', $contract->id), [
        'rating_communication' => 5,
        'rating_quality' => 5,
        'rating_value' => 5,
        'comment' => 'Smooth milestone execution from planning to release.',
    ])->assertSessionHasNoErrors()->assertRedirect();

    // Gig detail, seller profile, and /seller/reviews render reviews cleanly
    $this->get(route('gigs.show', ['username' => $seller->username, 'slug' => $gig->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('gigs/show')->has('reviews', 1));

    $this->get(route('sellers.show', $seller->username))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('sellers/show')->has('reviews', 2));

    $this->actingAs($seller)->get(route('seller.reviews.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('seller/reviews')->has('reviews', 2));
});

it('recomputes seller metrics and upgrades seller level tiers when requirements are met', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'gig' => $gig] = setupTrustActors();

    // Configure clear threshold or complete 3 orders ($120 each -> $288 total net > $250) with >=4.2 rating
    for ($i = 0; $i < 3; $i++) {
        $order = createOrderAtStatus($buyer, $seller, $gig, OrderStatus::Completed, 12000);
        $this->actingAs($buyer)->post(route('orders.reviews.store', $order->id), [
            'rating_communication' => 5,
            'rating_quality' => 5,
            'rating_value' => 5,
            'comment' => "Verified 5-star project completion number {$i}.",
        ])->assertSessionHasNoErrors();
    }

    $this->artisan('sellers:recompute-levels')->assertSuccessful();

    /** @var SellerProfile $profile */
    $profile = $seller->sellerProfile()->firstOrFail();
    expect($profile->level)->toBe(SellerLevel::Level1);
    expect($profile->completed_orders_count)->toBe(3);
    expect($profile->rating_avg)->toBe(5.0);
    expect($profile->on_time_rate)->toBe(100.0);
    expect($profile->completion_rate)->toBe(100.0);
});

it('handles dispute opening, auto-complete freeze, private evidence isolation, withdrawal, and escalation', function () {
    Storage::fake('local');

    ['buyer' => $buyer, 'seller' => $seller, 'otherUser' => $otherUser, 'support' => $support, 'gig' => $gig] = setupTrustActors();

    $order = createOrderAtStatus($buyer, $seller, $gig, OrderStatus::Delivered);
    $order->forceFill(['auto_complete_at' => now()->subMinute()])->save();

    $evidenceFile = UploadedFile::fake()->create('defect-report.pdf', 64, 'application/pdf');

    $this->actingAs($buyer)->post(route('orders.disputes.store', $order->id), [
        'reason_category' => 'quality_issue',
        'summary' => 'Missing automated regression test coverage promised in scope',
        'description' => 'Delivered codebase does not include the documented test suite or API validation.',
        'files' => [$evidenceFile],
    ])->assertSessionHasNoErrors()->assertRedirect();

    /** @var Dispute $dispute */
    $dispute = Dispute::query()->where('order_id', $order->id)->firstOrFail();
    expect($order->fresh()?->status)->toBe(OrderStatus::Disputed);

    // Overdue auto-complete command skips Disputed orders cleanly
    $this->artisan('orders:auto-complete')->assertSuccessful();
    expect($order->fresh()?->status)->toBe(OrderStatus::Disputed);

    // Private evidence download restricted to parties & staff
    $this->actingAs($otherUser)->get(route('disputes.show', $dispute->id))->assertForbidden();
    $evId = $dispute->evidence()->firstOrFail()->id;
    $this->actingAs($otherUser)->get(route('disputes.evidence.download', ['dispute' => $dispute->id, 'evidence' => $evId, 'index' => 0]))->assertForbidden();
    $this->actingAs($seller)->get(route('disputes.evidence.download', ['dispute' => $dispute->id, 'evidence' => $evId, 'index' => 0]))->assertOk();

    // Support Agent claims case and writes internal note (hidden from buyer & seller)
    $this->actingAs($support)->post(route('support.disputes.claim', $dispute->id))->assertRedirect();
    expect($dispute->fresh()?->status)->toBe(DisputeStatus::UnderReview);

    $internalFile = UploadedFile::fake()->create('internal-audit.txt', 16, 'text/plain');
    $this->actingAs($support)->post(route('disputes.evidence.store', $dispute->id), [
        'body' => 'Internal staff note: verified git commit logs against package description.',
        'is_internal_note' => true,
        'files' => [$internalFile],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $internalEv = $dispute->evidence()->where('is_internal_note', true)->firstOrFail();

    // Buyer cannot see internal note in Inertia payload or download internal staff attachment
    $this->actingAs($buyer)->get(route('disputes.show', $dispute->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('disputes/show')->has('evidence', 1));
    $this->actingAs($buyer)->get(route('disputes.evidence.download', ['dispute' => $dispute->id, 'evidence' => $internalEv->id, 'index' => 0]))->assertForbidden();

    // Support agent sees internal notes, can escalate, CANNOT execute binding financial settlement
    $this->actingAs($support)->get(route('disputes.show', $dispute->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('evidence', 2));

    $this->actingAs($support)->post(route('support.disputes.resolve', $dispute->id), [
        'resolution_type' => 'full_refund',
        'resolution_note' => 'Unauthorized support resolution attempt.',
    ])->assertForbidden();

    $this->actingAs($support)->post(route('support.disputes.escalate', $dispute->id), [
        'note' => 'Needs senior admin partial refund allocation after review.',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($dispute->fresh()?->status)->toBe(DisputeStatus::Escalated);

    // Claimant withdrawing dispute restores Order cleanly back to previous Delivered status
    $this->actingAs($buyer)->post(route('disputes.withdraw', $dispute->id))->assertRedirect();
    expect($dispute->fresh()?->status)->toBe(DisputeStatus::Closed);
    expect($order->fresh()?->status)->toBe(OrderStatus::Delivered);
});

it('settles order disputes cleanly across full refund, release to seller, and partial split with balanced ledger', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'admin' => $admin, 'gig' => $gig] = setupTrustActors();

    // Case 1: Full Refund ($100 subtotal + $5 fee = $105 total)
    $orderRefund = createOrderAtStatus($buyer, $seller, $gig, OrderStatus::InProgress, 10000);
    $this->actingAs($buyer)->post(route('orders.disputes.store', $orderRefund->id), [
        'reason_category' => 'unresponsive',
        'summary' => 'No kickoff response after requirements submitted',
        'description' => str_repeat('Buyer opened unresponsive case. ', 2),
    ]);
    $d1 = Dispute::query()->where('order_id', $orderRefund->id)->firstOrFail();

    $this->actingAs($admin)->post(route('support.disputes.resolve', $d1->id), [
        'resolution_type' => 'full_refund',
        'resolution_note' => 'Zero work delivered; issuing full refund to buyer.',
    ])->assertSessionHasNoErrors();

    expect($d1->fresh()?->status)->toBe(DisputeStatus::Resolved);
    expect($orderRefund->fresh()?->status)->toBe(OrderStatus::Cancelled);
    expect(Invoice::query()->where('order_id', $orderRefund->id)->firstOrFail()->status)->toBe(InvoiceStatus::Refunded);

    // Case 2: Release Full to Seller
    $orderRelease = createOrderAtStatus($buyer, $seller, $gig, OrderStatus::Delivered, 10000);
    $this->actingAs($buyer)->post(route('orders.disputes.store', $orderRelease->id), [
        'reason_category' => 'other',
        'summary' => 'Minor cosmetic question on delivered build',
        'description' => str_repeat('Delivered scope actually fulfilled specs cleanly. ', 2),
    ]);
    $d2 = Dispute::query()->where('order_id', $orderRelease->id)->firstOrFail();

    $this->actingAs($admin)->post(route('support.disputes.resolve', $d2->id), [
        'resolution_type' => 'release_to_seller',
        'resolution_note' => 'Deliverables satisfy original brief criteria completely.',
    ])->assertSessionHasNoErrors();

    expect($orderRelease->fresh()?->status)->toBe(OrderStatus::Completed);

    // Case 3: Partial Split ($100 + $5 fee = $105.00 escrow; Buyer refunded $40.00, Seller & Platform split $65.00)
    $orderSplit = createOrderAtStatus($buyer, $seller, $gig, OrderStatus::Delivered, 10000);
    $this->actingAs($buyer)->post(route('orders.disputes.store', $orderSplit->id), [
        'reason_category' => 'scope_mismatch',
        'summary' => 'Phase 1 built cleanly, Phase 2 omitted from handover',
        'description' => str_repeat('Requesting partial split corresponding to finished Phase 1. ', 2),
    ]);
    $d3 = Dispute::query()->where('order_id', $orderSplit->id)->firstOrFail();

    $this->actingAs($admin)->post(route('support.disputes.resolve', $d3->id), [
        'resolution_type' => 'partial_split',
        'buyer_refund_dollars' => 40,
        'resolution_note' => 'Split 40 USD refund to buyer and remainder proportionally to seller/fees.',
    ])->assertSessionHasNoErrors();

    $d3->refresh();
    expect($d3->status)->toBe(DisputeStatus::Resolved);
    expect($d3->buyer_refund_cents)->toBe(4000);
    expect($d3->buyer_refund_cents + $d3->seller_payout_cents + $d3->platform_fee_cents)->toBe(10500);
    expect($orderSplit->fresh()?->status)->toBe(OrderStatus::Completed);
    expect(Payment::query()->where('order_id', $orderSplit->id)->firstOrFail()->status)->toBe(PaymentStatus::PartiallyRefunded);

    /** @var EscrowLedgerService $ledger */
    $ledger = app(EscrowLedgerService::class);
    expect($ledger->platformSummary()['escrow_held_cents'])->toBe(0);
    assertPhase7LedgerZeroSum();
});

it('freezes disputed contract milestones against buyer mutations and settles partial split cleanly', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'admin' => $admin, 'support' => $support] = setupTrustActors();

    $contract = Contract::query()->create([
        'contract_number' => Contract::generateContractNumber(),
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'title' => 'Disputed Milestone Contract',
        'contract_type' => JobContractType::Fixed,
        'agreed_amount_cents' => 40000,
        'status' => ContractStatus::Active,
        'started_at' => now(),
    ]);

    $milestone = ContractMilestone::query()->create([
        'contract_id' => $contract->id,
        'title' => 'Backend Integration',
        'amount_cents' => 40000, // +5% = $420 = 42000 cents captured
        'sort_order' => 0,
        'status' => MilestoneStatus::Draft,
    ]);

    $this->actingAs($buyer)->post(route('contracts.milestones.fund', ['contract' => $contract->id, 'milestone' => $milestone->id]))->assertRedirect();
    $this->actingAs($seller)->post(route('contracts.milestones.submit', ['contract' => $contract->id, 'milestone' => $milestone->id]), [
        'submission_note' => 'Delivered backend integration modules and unit tests.',
    ])->assertRedirect();

    $this->actingAs($buyer)->post(route('contracts.milestones.disputes.store', ['contract' => $contract->id, 'milestone' => $milestone->id]), [
        'reason_category' => 'quality_issue',
        'summary' => 'API latency exceeded threshold under load',
        'description' => str_repeat('Milestone backend integration needs partial split adjustment. ', 2),
    ])->assertRedirect();

    expect($contract->fresh()?->status)->toBe(ContractStatus::Disputed);

    // Direct buyer approval/refund blocked cleanly while contract is disputed
    $this->actingAs($buyer)->post(route('contracts.milestones.approve', ['contract' => $contract->id, 'milestone' => $milestone->id]))
        ->assertSessionHasErrors('milestone');

    $dispute = Dispute::query()->where('contract_id', $contract->id)->firstOrFail();

    // Support queue renders active dispute cleanly
    $this->actingAs($support)->get(route('support.disputes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('support/disputes')->has('disputes', 1));

    // Admin settles $120 buyer refund out of $420 milestone escrow
    $this->actingAs($admin)->post(route('support.disputes.resolve', $dispute->id), [
        'resolution_type' => 'partial_split',
        'buyer_refund_dollars' => 120,
        'resolution_note' => 'Refunded $120 to buyer for tuning overhead; released remainder.',
    ])->assertSessionHasNoErrors();

    expect($dispute->fresh()?->status)->toBe(DisputeStatus::Resolved);
    expect($milestone->fresh()?->status)->toBe(MilestoneStatus::Approved);
    expect($contract->fresh()?->status)->toBe(ContractStatus::Completed);

    /** @var EscrowLedgerService $ledger */
    $ledger = app(EscrowLedgerService::class);
    expect($ledger->platformSummary()['escrow_held_cents'])->toBe(0);
    assertPhase7LedgerZeroSum();
});
