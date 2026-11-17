<?php

use App\Actions\Orders\CancelOrderAction;
use App\Actions\Orders\CaptureOrderPaymentAction;
use App\Actions\Orders\CompleteOrderAction;
use App\Enums\ContractStatus;
use App\Enums\GigPackageTier;
use App\Enums\InvoiceStatus;
use App\Enums\JobContractType;
use App\Enums\KycDocumentType;
use App\Enums\KycStatus;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\MilestoneStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\TimesheetStatus;
use App\Enums\WithdrawalStatus;
use App\Models\BillingProfile;
use App\Models\Category;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\ContractTimesheet;
use App\Models\Gig;
use App\Models\GigPackage;
use App\Models\Invoice;
use App\Models\KycVerification;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PayoutMethod;
use App\Models\PlatformSetting;
use App\Models\SellerProfile;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\EscrowLedgerService;
use App\Services\OrderFeeCalculator;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array{buyer: User, seller: User, otherUser: User, admin: User, gig: Gig}
 */
function setupPhase6Actors(bool $approveKyc = true): array
{
    $category = Category::query()->where('level', 1)->firstOrFail();

    $buyer = User::factory()->buyer()->create([
        'username' => 'w_buyer_'.fake()->unique()->numberBetween(100, 9999),
    ]);

    $seller = User::factory()->seller()->create([
        'username' => 'w_seller_'.fake()->unique()->numberBetween(100, 9999),
        'country_code' => 'GB',
    ]);
    SellerProfile::query()->create([
        'user_id' => $seller->id,
        'display_name' => $seller->name,
        'tagline' => 'Verified specialist',
        'onboarding_step' => 4,
    ])->forceFill(['onboarding_completed_at' => now()])->save();

    if ($approveKyc) {
        $kyc = KycVerification::query()->create([
            'user_id' => $seller->id,
            'document_type' => KycDocumentType::Passport,
            'document_number_last4' => '4242',
            'document_number_encrypted' => 'GB-4242',
            'country_code' => 'GB',
            'front_path' => 'kyc/front.txt',
            'selfie_path' => 'kyc/selfie.txt',
        ]);
        $kyc->forceFill(['status' => KycStatus::Approved, 'reviewed_at' => now()])->save();
    }

    $otherUser = User::factory()->buyer()->create([
        'username' => 'w_other_'.fake()->unique()->numberBetween(100, 9999),
    ]);

    $admin = User::factory()->create([
        'username' => 'w_admin_'.fake()->unique()->numberBetween(100, 9999),
        'is_staff' => true,
    ]);
    $admin->assignRole(Role::Admin->value);

    $gig = Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $category->id,
        'title' => 'I will build production billing and escrow systems',
        'min_price_cents' => 10000,
    ]);

    GigPackage::query()->create([
        'gig_id' => $gig->id,
        'tier' => GigPackageTier::Basic,
        'name' => 'Basic',
        'description' => 'Standard delivery package',
        'delivery_days' => 5,
        'revisions' => 2,
        'price_cents' => 10000,
        'features' => ['source_code' => true],
        'is_active' => true,
    ]);

    return compact('buyer', 'seller', 'otherUser', 'admin', 'gig');
}

function createAndCompleteOrderForSeller(User $buyer, User $seller, Gig $gig, int $subtotalCents = 10000): Order
{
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
        'package_description' => 'Standard delivery package',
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
        'idempotency_key' => 'ord_'.$order->id.'_'.Str::uuid()->toString(),
        'amount_cents' => $fees['total_cents'],
        'currency' => 'USD',
        'status' => PaymentStatus::Pending,
    ]);

    /** @var CaptureOrderPaymentAction $capture */
    $capture = app(CaptureOrderPaymentAction::class);
    $order = $capture->execute($order, $payment, 'pi_sbx_'.Str::random(16));

    $order->forceFill(['status' => OrderStatus::Delivered, 'delivered_at' => now()])->save();

    /** @var CompleteOrderAction $complete */
    $complete = app(CompleteOrderAction::class);

    return $complete->execute($order, $buyer->id);
}

function assertPhase6GlobalLedgerBalanced(): void
{
    $debits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Debit->value)->sum('amount_cents');
    $credits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Credit->value)->sum('amount_cents');

    expect($debits)->toBe($credits)->and($debits)->toBeGreaterThan(0);
}

it('settles matured pending clearance entries idempotently while keeping unmatured entries locked', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'gig' => $gig] = setupPhase6Actors();

    $orderMatured = createAndCompleteOrderForSeller($buyer, $seller, $gig, 10000); // $80.00 net
    $orderPending = createAndCompleteOrderForSeller($buyer, $seller, $gig, 5000);  // $40.00 net

    // Fast-forward maturity of order 1's EscrowRelease entry
    LedgerEntry::query()
        ->where('order_id', $orderMatured->id)
        ->where('entry_type', LedgerEntryType::EscrowRelease->value)
        ->where('direction', LedgerDirection::Credit->value)
        ->update(['available_at' => now()->subHour()]);

    $this->artisan('wallet:settle-clearance')->assertSuccessful();
    // Second run must be strictly idempotent (zero duplicate clearance entries)
    $this->artisan('wallet:settle-clearance')->assertSuccessful();

    expect(LedgerEntry::query()->where('entry_type', LedgerEntryType::ClearanceSettled->value)->count())->toBe(2);

    /** @var EscrowLedgerService $ledger */
    $ledger = app(EscrowLedgerService::class);
    $balances = $ledger->sellerBalances($seller->id);

    expect($balances['available_cents'])->toBe($orderMatured->seller_net_cents);
    expect($balances['pending_clearance_cents'])->toBe($orderPending->seller_net_cents);
    expect($balances['lifetime_net_cents'])->toBe($orderMatured->seller_net_cents + $orderPending->seller_net_cents);

    assertPhase6GlobalLedgerBalanced();
});

it('enforces kyc, minimum payout, payout account management, and prevents double withdrawal race conditions', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'gig' => $gig] = setupPhase6Actors(approveKyc: false);

    // Zero clearance window for immediate availability in this test
    $feeSchedule = PlatformSetting::feeSchedule();
    $feeSchedule['clearance_days'] = 0;
    PlatformSetting::setValue('fee_schedule', $feeSchedule);

    createAndCompleteOrderForSeller($buyer, $seller, $gig, 10000); // $80.00 net available

    // Seller adds payout methods via endpoint
    $this->actingAs($seller)->post(route('seller.payout-methods.store'), [
        'type' => 'paypal',
        'label' => 'Primary PayPal USD',
        'account_identifier' => 'sofia@paypal.example',
        'make_default' => true,
    ])->assertRedirect();

    /** @var PayoutMethod $paypal */
    $paypal = $seller->payoutMethods()->firstOrFail();
    expect($paypal->is_default)->toBeTrue();

    // KYC unapproved -> withdrawal blocked cleanly
    $this->actingAs($seller)->post(route('seller.withdrawals.store'), [
        'payout_method_id' => $paypal->id,
        'amount_dollars' => 50,
    ])->assertSessionHasErrors('kyc');

    // Approve KYC -> verify below-$20 minimum fails cleanly
    $kyc = KycVerification::query()->create([
        'user_id' => $seller->id,
        'document_type' => KycDocumentType::Passport,
        'document_number_last4' => '9988',
        'document_number_encrypted' => 'GB-9988',
        'country_code' => 'GB',
        'front_path' => 'kyc/f.txt',
        'selfie_path' => 'kyc/s.txt',
    ]);
    $kyc->forceFill(['status' => KycStatus::Approved, 'reviewed_at' => now()])->save();

    $this->actingAs($seller)->post(route('seller.withdrawals.store'), [
        'payout_method_id' => $paypal->id,
        'amount_dollars' => 10,
    ])->assertSessionHasErrors('amount_dollars');

    // Request valid $50.00 -> available_cents immediately drops from $80.00 to $30.00
    $this->actingAs($seller)->post(route('seller.withdrawals.store'), [
        'payout_method_id' => $paypal->id,
        'amount_dollars' => 50,
        'seller_note' => 'Monthly payout',
    ])->assertSessionHasNoErrors()->assertRedirect();

    /** @var EscrowLedgerService $ledger */
    $ledger = app(EscrowLedgerService::class);
    expect($ledger->sellerBalances($seller->id)['available_cents'])->toBe(3000);

    // Concurrent / second $50.00 attempt fails cleanly -> prevents double spend!
    $this->actingAs($seller)->post(route('seller.withdrawals.store'), [
        'payout_method_id' => $paypal->id,
        'amount_dollars' => 50,
    ])->assertSessionHasErrors('amount_dollars');

    /** @var Withdrawal $withdrawal */
    $withdrawal = Withdrawal::query()->where('user_id', $seller->id)->firstOrFail();

    // Cancelling while pending reverses hold and restores $80.00 available
    $this->actingAs($seller)->post(route('seller.withdrawals.cancel', $withdrawal->id))->assertRedirect();

    expect($withdrawal->fresh()?->status)->toBe(WithdrawalStatus::Cancelled);
    expect($ledger->sellerBalances($seller->id)['available_cents'])->toBe(8000);
    assertPhase6GlobalLedgerBalanced();
});

it('runs admin payout approval and rejection workflows with strict rbac and ledger balance checks', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'otherUser' => $otherUser, 'admin' => $admin, 'gig' => $gig] = setupPhase6Actors();

    $feeSchedule = PlatformSetting::feeSchedule();
    $feeSchedule['clearance_days'] = 0;
    PlatformSetting::setValue('fee_schedule', $feeSchedule);

    createAndCompleteOrderForSeller($buyer, $seller, $gig, 20000); // $160.00 net available

    $method = PayoutMethod::query()->create([
        'user_id' => $seller->id,
        'type' => 'stripe_connect',
        'label' => 'UK Stripe Payout',
        'currency' => 'USD',
        'masked_account' => 'acct_****4242',
        'details_encrypted' => ['identifier' => 'acct_test_4242'],
        'is_default' => true,
    ]);

    // Submit 2 separate $50 withdrawals ($100 held, $60 left available)
    $this->actingAs($seller)->post(route('seller.withdrawals.store'), [
        'payout_method_id' => $method->id,
        'amount_dollars' => 50,
    ])->assertSessionHasNoErrors();

    $this->actingAs($seller)->post(route('seller.withdrawals.store'), [
        'payout_method_id' => $method->id,
        'amount_dollars' => 50,
    ])->assertSessionHasNoErrors();

    [$w1, $w2] = Withdrawal::query()->where('user_id', $seller->id)->orderBy('id')->get()->all();

    // Non-admin cannot access admin withdrawals queue or approve payouts
    $this->actingAs($otherUser)->get(route('admin.withdrawals.index'))->assertForbidden();
    $this->actingAs($seller)->post(route('admin.withdrawals.approve', $w1->id))->assertForbidden();

    // Admin views queue and marks #1 Paid + rejects #2
    $this->actingAs($admin)->get(route('admin.withdrawals.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/withdrawals/index')->has('withdrawals', 2));

    $this->actingAs($admin)->post(route('admin.withdrawals.approve', $w1->id), [
        'provider_reference' => 'po_live_987654',
        'admin_note' => 'Settled via Stripe Express',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $w1->refresh();
    expect($w1->status)->toBe(WithdrawalStatus::Paid);
    expect($w1->provider_reference)->toBe('po_live_987654');

    $this->actingAs($admin)->post(route('admin.withdrawals.reject', $w2->id), [
        'admin_note' => 'Bank IBAN mismatch detected during compliance review.',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $w2->refresh();
    expect($w2->status)->toBe(WithdrawalStatus::Rejected);

    /** @var EscrowLedgerService $ledger */
    $ledger = app(EscrowLedgerService::class);
    // $160 initial - $50 paid = $110 available (since rejected $50 returned cleanly)
    expect($ledger->sellerBalances($seller->id)['available_cents'])->toBe(11000);
    assertPhase6GlobalLedgerBalanced();

    // Verify seller earnings workspace renders cleanly
    $this->actingAs($seller)->get(route('seller.earnings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('seller/earnings')
            ->where('balances.available_cents', 11000)
            ->where('balances.withdrawn_total_cents', 5000)
        );
});

it('auto-issues tax invoices with vat id, streams genuine pdf binaries, and syncs refunds', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'otherUser' => $otherUser, 'admin' => $admin, 'gig' => $gig] = setupPhase6Actors();

    // Buyer saves company billing profile + VAT ID
    $this->actingAs($buyer)->put(route('billing.profile.update'), [
        'company_name' => 'Northbridge Ventures Ltd.',
        'vat_id' => 'gb99887766',
        'country_code' => 'gb',
        'address_line1' => '10 Bishopsgate',
        'city' => 'London',
        'postal_code' => 'EC2N 4BQ',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $profile = BillingProfile::query()->where('user_id', $buyer->id)->firstOrFail();
    expect($profile->vat_id)->toBe('GB99887766');

    $order = createAndCompleteOrderForSeller($buyer, $seller, $gig, 10000);

    /** @var Invoice $invoice */
    $invoice = Invoice::query()->where('order_id', $order->id)->firstOrFail();
    expect($invoice->status)->toBe(InvoiceStatus::Issued);
    expect($invoice->billing_details['vat_id'])->toBe('GB99887766');
    expect($invoice->total_cents)->toBe($order->total_cents);

    // Billing portal & invoice Inertia pages render cleanly
    $this->actingAs($buyer)->get(route('billing.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('billing/index')->has('invoices', 1));

    $this->actingAs($buyer)->get(route('invoices.show', $invoice->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('billing/invoice')->where('invoice.invoice_number', $invoice->invoice_number));

    // Authentic PDF binary download verified
    $pdfResponse = $this->actingAs($buyer)->get(route('invoices.download', $invoice->id))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $pdfContent = $pdfResponse->getContent();
    expect($pdfContent)->toStartWith('%PDF-1.4')
        ->toContain('%%EOF')
        ->toContain($invoice->invoice_number)
        ->toContain('GB99887766');

    // Authorization: unrelated user blocked (403); admin with finance.view allowed (200)
    $this->actingAs($otherUser)->get(route('invoices.download', $invoice->id))->assertForbidden();
    $this->actingAs($admin)->get(route('invoices.download', $invoice->id))->assertOk();

    // Order refund via CancelOrderAction updates linked invoice status cleanly
    $buyer2 = User::factory()->buyer()->create(['username' => 'w_buyer2_'.fake()->unique()->numberBetween(100, 9999)]);
    /** @var OrderFeeCalculator $calc */
    $calc = app(OrderFeeCalculator::class);
    $fees = $calc->calculate(5000, 0, 5);
    $orderRefund = Order::query()->create([
        'order_number' => Order::generateOrderNumber(),
        'gig_id' => $gig->id,
        'buyer_id' => $buyer2->id,
        'seller_id' => $seller->id,
        'gig_title' => $gig->title,
        'package_tier' => GigPackageTier::Basic,
        'package_name' => 'Basic',
        'package_description' => 'Standard delivery package',
        'delivery_days' => 5,
        'revisions_allowed' => 2,
        'unit_price_cents' => 5000,
        'extras_cents' => 0,
        'subtotal_cents' => $fees['subtotal_cents'],
        'buyer_fee_cents' => $fees['buyer_fee_cents'],
        'seller_commission_cents' => $fees['seller_commission_cents'],
        'seller_net_cents' => $fees['seller_net_cents'],
        'total_cents' => $fees['total_cents'],
        'currency' => 'USD',
        'status' => OrderStatus::PendingPayment,
    ]);
    $pay2 = Payment::query()->create([
        'order_id' => $orderRefund->id,
        'purpose' => 'order',
        'buyer_id' => $buyer2->id,
        'gateway' => 'sandbox',
        'idempotency_key' => 'ord_'.$orderRefund->id.'_'.Str::uuid()->toString(),
        'amount_cents' => $fees['total_cents'],
        'currency' => 'USD',
        'status' => PaymentStatus::Pending,
    ]);
    $orderRefund = app(CaptureOrderPaymentAction::class)->execute($orderRefund, $pay2, 'pi_ref_'.Str::random(12));
    $refundInv = Invoice::query()->where('order_id', $orderRefund->id)->firstOrFail();
    expect($refundInv->status)->toBe(InvoiceStatus::Issued);

    app(CancelOrderAction::class)->execute($orderRefund, $buyer2->id, 'Mutually agreed cancellation');
    expect($refundInv->fresh()?->status)->toBe(InvoiceStatus::Refunded);
    assertPhase6GlobalLedgerBalanced();
});

it('supports switching display currencies across public and authenticated pages', function () {
    $user = User::factory()->buyer()->create();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('currency.code', 'USD')
            ->where('currency.rate', 1)
        );

    $this->actingAs($user)
        ->post(route('currency.update'), ['currency' => 'BDT'])
        ->assertRedirect();

    expect($user->fresh()?->currency)->toBe('BDT');

    $this->actingAs($user->fresh())
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('currency.code', 'BDT')
            ->where('currency.symbol', '৳')
        );

    // Unsupported currency code rejected cleanly
    $this->actingAs($user)
        ->post(route('currency.update'), ['currency' => 'ZZZ'])
        ->assertSessionHasErrors('currency');
});

it('auto-issues invoices across contract milestones, hourly timesheets, and connects purchases', function () {
    ['buyer' => $buyer, 'seller' => $seller] = setupPhase6Actors();

    $fixedContract = Contract::query()->create([
        'contract_number' => Contract::generateContractNumber(),
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'title' => 'Phase 6 Milestone Invoice Contract',
        'contract_type' => JobContractType::Fixed,
        'agreed_amount_cents' => 30000,
        'status' => ContractStatus::Active,
        'started_at' => now(),
    ]);

    $milestone = ContractMilestone::query()->create([
        'contract_id' => $fixedContract->id,
        'title' => 'Discovery & Spec',
        'amount_cents' => 30000,
        'sort_order' => 0,
        'status' => MilestoneStatus::Draft,
    ]);

    $this->actingAs($buyer)->post(route('contracts.milestones.fund', ['contract' => $fixedContract->id, 'milestone' => $milestone->id]))->assertRedirect();

    $msInvoice = Invoice::query()->where('contract_id', $fixedContract->id)->where('purpose', 'milestone')->firstOrFail();
    expect($msInvoice->fee_cents)->toBe(1500); // 5% buyer fee on $300 = $15
    expect($msInvoice->total_cents)->toBe(31500);
    expect($msInvoice->status)->toBe(InvoiceStatus::Issued);

    $this->actingAs($buyer)->post(route('contracts.milestones.refund', ['contract' => $fixedContract->id, 'milestone' => $milestone->id]), [
        'reason' => 'Refund requested to verify invoice status sync',
    ])->assertRedirect();

    expect($msInvoice->fresh()?->status)->toBe(InvoiceStatus::Refunded);

    $hourlyContract = Contract::query()->create([
        'contract_number' => Contract::generateContractNumber(),
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'title' => 'Phase 6 Hourly Invoice Contract',
        'contract_type' => JobContractType::Hourly,
        'agreed_amount_cents' => 5000,
        'weekly_hour_limit' => 20,
        'status' => ContractStatus::Active,
        'started_at' => now(),
    ]);

    $timesheet = ContractTimesheet::query()->create([
        'contract_id' => $hourlyContract->id,
        'seller_id' => $seller->id,
        'week_start' => '2026-11-09',
        'week_end' => '2026-11-15',
        'entries' => [['date' => '2026-11-10', 'minutes' => 120, 'memo' => 'API Architecture']],
        'total_minutes' => 120,
        'hourly_rate_cents' => 5000,
        'subtotal_cents' => 10000,
        'status' => TimesheetStatus::Submitted,
        'submitted_at' => now(),
    ]);

    $this->actingAs($buyer)->post(route('contracts.timesheets.approve', ['contract' => $hourlyContract->id, 'timesheet' => $timesheet->id]))->assertRedirect();

    $tsInvoice = Invoice::query()->where('contract_id', $hourlyContract->id)->where('purpose', 'timesheet')->firstOrFail();
    expect($tsInvoice->subtotal_cents)->toBe(10000);
    expect($tsInvoice->fee_cents)->toBe(500);

    $this->actingAs($seller)->post(route('seller.connects.purchase'), ['bundle_key' => 'starter'])->assertRedirect();
    $connectsInvoice = Invoice::query()->where('user_id', $seller->id)->where('purpose', 'connects')->firstOrFail();
    expect($connectsInvoice->total_cents)->toBe(600);

    assertPhase6GlobalLedgerBalanced();
});
