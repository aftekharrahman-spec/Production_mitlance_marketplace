<?php

use App\Actions\Orders\CaptureOrderPaymentAction;
use App\Actions\Orders\CompleteOrderAction;
use App\Enums\GigPackageTier;
use App\Enums\KycDocumentType;
use App\Enums\KycStatus;
use App\Enums\LedgerDirection;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PayoutMethodType;
use App\Enums\WithdrawalStatus;
use App\Models\AuditLog;
use App\Models\BidcoinTransaction;
use App\Models\Category;
use App\Models\ConnectsTransaction;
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
use App\Models\StripeWebhookEvent;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\OrderFeeCalculator;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\StarterAccountsSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Helper to generate a valid Stripe-Signature header for webhook testing.
 */
function signStripeWebhook(string $rawPayload, string $secret, ?int $timestamp = null): string
{
    $ts = $timestamp ?? time();
    $sig = hash_hmac('sha256', "{$ts}.{$rawPayload}", $secret);

    return "t={$ts},v1={$sig}";
}

function activateStripeVault(string $mode = 'stripe_test', bool $connectPayouts = false): array
{
    $isLive = $mode === 'stripe_live';
    $pk = $isLive ? 'pk_live_51MitlanceLivePubKey99887766' : 'pk_test_51MitlanceTestPubKey11223344';
    $sk = $isLive ? 'sk_live_51MitlanceLiveSecret99887766' : 'sk_test_51MitlanceTestSecret11223344';
    $wh = 'whsec_mitlance_test_signing_secret_55443322';

    PlatformSetting::setValue('stripe_settings', [
        'mode' => $mode,
        'publishable_key' => $pk,
        'secret_key_encrypted' => Crypt::encryptString($sk),
        'webhook_secret_encrypted' => Crypt::encryptString($wh),
        'statement_descriptor' => 'MITLANCE',
        'connect_payouts_enabled' => $connectPayouts,
        'connect_default_country' => 'US',
        'last_verified_at' => null,
        'last_verified_account_id' => null,
    ]);

    return compact('pk', 'sk', 'wh');
}

test('super admin encrypted stripe vault enforces rbac, validates key prefixes, masks secrets, and verifies live connection', function () {
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);

    $superAdmin = User::query()->where('email', 'superadmin@mitlance.com')->firstOrFail();
    $admin = User::query()->where('email', 'admin@mitlance.com')->firstOrFail();
    $support = User::query()->where('email', 'support@mitlance.com')->firstOrFail();
    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();

    // Non-Super-Admin roles are strictly blocked from /admin/payments and credential mutations
    foreach ([$admin, $support, $seller, $buyer] as $unauthorized) {
        $this->actingAs($unauthorized)->get(route('admin.payments.index'))->assertForbidden();
        $this->actingAs($unauthorized)->put(route('admin.payments.stripe.update'), [
            'mode' => 'sandbox',
            'connect_payouts_enabled' => false,
            'connect_default_country' => 'US',
        ])->assertForbidden();
        $this->actingAs($unauthorized)->post(route('admin.payments.stripe.test'))->assertForbidden();
    }

    // Super Admin can access Stripe Control Center
    $this->actingAs($superAdmin)
        ->get(route('admin.payments.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/payments/index')
            ->where('stripe.mode', 'sandbox')
            ->where('stripe.is_stripe_active', false));

    // Mode / Key prefix mismatch strictly rejected (cannot put sk_test_ into stripe_live!)
    $this->actingAs($superAdmin)
        ->put(route('admin.payments.stripe.update'), [
            'mode' => 'stripe_live',
            'publishable_key' => 'pk_live_valid_123456',
            'secret_key' => 'sk_test_wrong_prefix_999',
            'webhook_secret' => 'whsec_valid_123456',
            'statement_descriptor' => 'MITLANCE',
            'connect_payouts_enabled' => true,
            'connect_default_country' => 'US',
        ])
        ->assertSessionHasErrors('secret_key');

    // Invalid webhook secret prefix rejected
    $this->actingAs($superAdmin)
        ->put(route('admin.payments.stripe.update'), [
            'mode' => 'stripe_test',
            'publishable_key' => 'pk_test_valid_123456',
            'secret_key' => 'sk_test_valid_1234567890',
            'webhook_secret' => 'not_a_whsec_key',
            'statement_descriptor' => 'MITLANCE',
            'connect_payouts_enabled' => false,
            'connect_default_country' => 'US',
        ])
        ->assertSessionHasErrors('webhook_secret');

    // Valid Live Stripe credentials saved encrypted at rest and never exposed in plaintext
    $liveSecret = 'sk_live_51SuperSecretLiveKey987654321';
    $liveWh = 'whsec_51SuperSecretWebhookKey123456';

    $this->actingAs($superAdmin)
        ->put(route('admin.payments.stripe.update'), [
            'mode' => 'stripe_live',
            'publishable_key' => 'pk_live_51PublicLiveKey123456',
            'secret_key' => $liveSecret,
            'webhook_secret' => $liveWh,
            'statement_descriptor' => 'MITLANCE HQ',
            'connect_payouts_enabled' => true,
            'connect_default_country' => 'US',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $rawStored = PlatformSetting::stripeSettings();
    expect($rawStored['mode'])->toBe('stripe_live')
        ->and($rawStored['secret_key_encrypted'])->not->toBe($liveSecret)
        ->and(PlatformSetting::decryptedStripeSecret())->toBe($liveSecret)
        ->and(PlatformSetting::decryptedStripeWebhookSecret())->toBe($liveWh);

    // Safe Inertia payload masks secrets and NEVER leaks plaintext or ciphertext
    $safe = PlatformSetting::safeStripeSettings();
    expect($safe['has_secret_key'])->toBeTrue()
        ->and($safe['secret_key_masked'])->toContain('••••4321')
        ->and($safe['secret_key_masked'])->not->toContain('SuperSecret')
        ->and($safe['is_stripe_active'])->toBeTrue()
        ->and($safe['is_live_mode'])->toBeTrue()
        ->and($safe['is_connect_ready'])->toBeTrue();

    // Audit log is recorded with zero secret leakage
    $auditEntry = AuditLog::query()->where('action', 'stripe.settings_updated')->latest('id')->firstOrFail();
    expect(json_encode($auditEntry->metadata))->not->toContain($liveSecret)
        ->and(json_encode($auditEntry->metadata))->not->toContain($liveWh);

    // Live Stripe connection probe returns verified account & USD balance
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response([
            'id' => 'acct_1MitlanceLivePlatform',
            'email' => 'finance@mitlance.com',
            'country' => 'US',
            'default_currency' => 'usd',
            'charges_enabled' => true,
            'payouts_enabled' => true,
            'business_profile' => ['name' => 'Mitlance Global LLC'],
        ], 200),
        'https://api.stripe.com/v1/balance' => Http::response([
            'livemode' => true,
            'available' => [['currency' => 'usd', 'amount' => 425000]],
            'pending' => [['currency' => 'usd', 'amount' => 98000]],
        ], 200),
    ]);

    $this->actingAs($superAdmin)
        ->postJson(route('admin.payments.stripe.test'))
        ->assertOk()
        ->assertJson([
            'ok' => true,
            'account' => [
                'account_id' => 'acct_1MitlanceLivePlatform',
                'business_name' => 'Mitlance Global LLC',
                'livemode' => true,
                'available_usd_cents' => 425000,
                'pending_usd_cents' => 98000,
            ],
        ]);

    expect(PlatformSetting::stripeSettings()['last_verified_account_id'])->toBe('acct_1MitlanceLivePlatform');
});

test('bidcoin and connects purchases redirect to official stripe checkout with zero premature credit and resist webhook attacks', function () {
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);
    $creds = activateStripeVault('stripe_test');

    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $otherSeller = User::factory()->seller()->create(['username' => 'other_bidcoin_seller']);
    $beforeBidcoins = $seller->bidcoin_balance;
    $beforeConnects = $seller->connects_balance;

    Http::fake([
        'https://api.stripe.com/v1/checkout/sessions' => Http::sequence()
            ->push(['id' => 'cs_test_bidcoin_001', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_bidcoin_001'], 200)
            ->push(['id' => 'cs_test_connects_001', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_connects_001'], 200)
            ->push(['id' => 'cs_test_cancel_001', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_cancel_001'], 200),
        'https://api.stripe.com/v1/checkout/sessions/cs_test_bidcoin_001*' => Http::response([
            'id' => 'cs_test_bidcoin_001',
            'payment_status' => 'paid',
            'amount_total' => 2400,
            'currency' => 'usd',
            'payment_intent' => ['id' => 'pi_test_bidcoin_001'],
            'metadata' => ['purpose' => 'bidcoins'],
        ], 200),
        'https://api.stripe.com/v1/checkout/sessions/cs_test_connects_001*' => Http::response([
            'id' => 'cs_test_connects_001',
            'payment_status' => 'paid',
            'amount_total' => 600,
            'currency' => 'usd',
            'payment_intent' => ['id' => 'pi_test_connects_001'],
            'metadata' => ['purpose' => 'connects'],
        ], 200),
    ]);

    // 1. Seller clicks Buy Pro Bidcoin Pack ($24.00 = 175 Bidcoins) -> opens Stripe Checkout, ZERO premature credit!
    $this->actingAs($seller)
        ->post(route('seller.bidcoins.purchase'), ['pack_key' => 'pro'])
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_bidcoin_001');

    $payment = Payment::query()->where('provider_session_id', 'cs_test_bidcoin_001')->firstOrFail();
    expect($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->gateway)->toBe('stripe')
        ->and($payment->amount_cents)->toBe(2400)
        ->and($seller->fresh()?->bidcoin_balance)->toBe($beforeBidcoins)
        ->and(BidcoinTransaction::query()->where('user_id', $seller->id)->where('type', 'pack_purchase')->count())->toBe(0)
        ->and(Invoice::query()->where('payment_id', $payment->id)->count())->toBe(0);

    // 2. Attack: Forged webhook signature -> 400, zero credit
    $validPayload = json_encode([
        'id' => 'evt_bidcoin_paid_001',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_test_bidcoin_001',
                'payment_status' => 'paid',
                'amount_total' => 2400,
                'currency' => 'usd',
                'payment_intent' => 'pi_test_bidcoin_001',
                'metadata' => ['payment_id' => (string) $payment->id, 'purpose' => 'bidcoins'],
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=forgedsignature',
        'CONTENT_TYPE' => 'application/json',
    ], $validPayload)->assertStatus(400);

    // 3. Attack: Expired webhook timestamp (>300s old) -> 400, zero credit
    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => signStripeWebhook($validPayload, $creds['wh'], time() - 600),
        'CONTENT_TYPE' => 'application/json',
    ], $validPayload)->assertStatus(400);

    // 4. Attack: Signed webhook with payment_status = 'unpaid' -> ignored, zero credit
    $unpaidPayload = json_encode([
        'id' => 'evt_bidcoin_unpaid_001',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_test_bidcoin_001',
                'payment_status' => 'unpaid',
                'amount_total' => 2400,
                'currency' => 'usd',
                'payment_intent' => 'pi_test_bidcoin_001',
                'metadata' => ['payment_id' => (string) $payment->id],
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => signStripeWebhook($unpaidPayload, $creds['wh']),
        'CONTENT_TYPE' => 'application/json',
    ], $unpaidPayload)->assertOk()->assertJson(['status' => 'ignored']);

    expect($seller->fresh()?->bidcoin_balance)->toBe($beforeBidcoins);

    // 5. Attack: Tampered amount_total (100 instead of 2400) -> 422 rejected, zero credit
    $tamperedPayload = json_encode([
        'id' => 'evt_bidcoin_tampered_001',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_test_bidcoin_001',
                'payment_status' => 'paid',
                'amount_total' => 100,
                'currency' => 'usd',
                'payment_intent' => 'pi_test_bidcoin_001',
                'metadata' => ['payment_id' => (string) $payment->id],
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => signStripeWebhook($tamperedPayload, $creds['wh']),
        'CONTENT_TYPE' => 'application/json',
    ], $tamperedPayload)->assertStatus(422);

    expect($seller->fresh()?->bidcoin_balance)->toBe($beforeBidcoins)
        ->and(StripeWebhookEvent::query()->where('event_id', 'evt_bidcoin_tampered_001')->value('status'))->toBe('failed');

    // 6. Attack: Unrelated user trying to claim return URL -> 403 Forbidden
    $this->actingAs($otherSeller)
        ->get(route('payments.stripe.return', ['session_id' => 'cs_test_bidcoin_001']))
        ->assertForbidden();

    // 7. Legitimate Signed Stripe Webhook -> credits +175 Bidcoins ONCE + Invoice + Balanced Ledger
    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => signStripeWebhook($validPayload, $creds['wh']),
        'CONTENT_TYPE' => 'application/json',
    ], $validPayload)->assertOk()->assertJson(['received' => true, 'status' => 'processed']);

    expect($seller->fresh()?->bidcoin_balance)->toBe($beforeBidcoins + 175)
        ->and($payment->fresh()?->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->fresh()?->provider_payment_id)->toBe('pi_test_bidcoin_001')
        ->and(Invoice::query()->where('payment_id', $payment->id)->count())->toBe(1);

    // 8. Replay & Concurrent Return URL Protection -> balance NEVER doubled!
    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => signStripeWebhook($validPayload, $creds['wh']),
        'CONTENT_TYPE' => 'application/json',
    ], $validPayload)->assertOk()->assertJson(['received' => true, 'duplicate' => true]);

    $this->actingAs($seller)
        ->get(route('payments.stripe.return', ['session_id' => 'cs_test_bidcoin_001']))
        ->assertRedirect(route('seller.bidcoins.index'));

    expect($seller->fresh()?->bidcoin_balance)->toBe($beforeBidcoins + 175)
        ->and(BidcoinTransaction::query()->where('user_id', $seller->id)->where('type', 'pack_purchase')->count())->toBe(1);

    // 9. Connects purchase fulfilled directly via Server-to-Server Return URL (before webhook arrives)
    $this->actingAs($seller)
        ->post(route('seller.connects.purchase'), ['bundle_key' => 'starter'])
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_connects_001');

    expect($seller->fresh()?->connects_balance)->toBe($beforeConnects);

    $this->actingAs($seller)
        ->get(route('payments.stripe.return', ['session_id' => 'cs_test_connects_001']))
        ->assertRedirect(route('seller.connects.index'));

    expect($seller->fresh()?->connects_balance)->toBe($beforeConnects + 40)
        ->and(ConnectsTransaction::query()->where('user_id', $seller->id)->where('type', 'bundle_purchase')->count())->toBe(1);

    // 10. Cancelled Stripe Checkout marks Payment Failed and credits ZERO Bidcoins
    $this->actingAs($seller)
        ->post(route('seller.bidcoins.purchase'), ['pack_key' => 'starter'])
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_cancel_001');

    $cancelPayment = Payment::query()->where('provider_session_id', 'cs_test_cancel_001')->firstOrFail();
    $this->actingAs($seller)
        ->get(route('payments.stripe.cancel', ['payment' => $cancelPayment->id]))
        ->assertRedirect(route('seller.bidcoins.index'));

    expect($cancelPayment->fresh()?->status)->toBe(PaymentStatus::Failed)
        ->and($seller->fresh()?->bidcoin_balance)->toBe($beforeBidcoins + 175);

    // Global double-entry zero-sum invariant holds strictly
    $debits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Debit->value)->sum('amount_cents');
    $credits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Credit->value)->sum('amount_cents');
    expect($debits)->toBeGreaterThan(0)->and($debits)->toBe($credits);
});

test('sandbox bypass is strictly blocked with 403 on orders whenever stripe gateway mode is active', function () {
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);
    activateStripeVault('stripe_test');

    $category = Category::query()->where('level', 1)->firstOrFail();
    $sub = Category::query()->where('parent_id', $category->id)->where('level', 2)->firstOrFail();
    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();

    $gig = Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $category->id,
        'subcategory_id' => $sub->id,
        'title' => 'I will deploy secure Stripe checkout systems',
        'min_price_cents' => 10000,
    ]);

    GigPackage::query()->create([
        'gig_id' => $gig->id,
        'tier' => GigPackageTier::Basic,
        'name' => 'Basic',
        'description' => 'Full Stripe setup',
        'delivery_days' => 3,
        'revisions' => 2,
        'price_cents' => 10000,
        'features' => ['source_code' => true],
        'is_active' => true,
    ]);

    // Attempting to submit gateway=sandbox while Stripe is active -> 403 Forbidden!
    $this->actingAs($buyer)
        ->post(route('orders.store'), [
            'gig_id' => $gig->id,
            'tier' => 'basic',
            'gateway' => 'sandbox',
        ])
        ->assertForbidden();

    // Legitimate checkout opens official Stripe Hosted Checkout
    Http::fake([
        'https://api.stripe.com/v1/checkout/sessions' => Http::response([
            'id' => 'cs_test_order_777',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_order_777',
        ], 200),
        'https://api.stripe.com/v1/checkout/sessions/cs_test_order_777*' => Http::response([
            'id' => 'cs_test_order_777',
            'payment_status' => 'paid',
            'amount_total' => 10500,
            'currency' => 'usd',
            'payment_intent' => ['id' => 'pi_test_order_777'],
            'metadata' => ['purpose' => 'order'],
        ], 200),
    ]);

    $this->actingAs($buyer)
        ->post(route('orders.store'), [
            'gig_id' => $gig->id,
            'tier' => 'basic',
        ])
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_order_777');

    $order = Order::query()->latest('id')->firstOrFail();

    // Even hitting sandbox confirmation endpoint directly returns 403 Forbidden!
    $this->actingAs($buyer)
        ->post(route('orders.pay.sandbox', $order))
        ->assertForbidden();

    expect($order->fresh()?->status)->toBe(OrderStatus::PendingPayment);

    // Server-to-server verified return completes order escrow cleanly
    $this->actingAs($buyer)
        ->get(route('orders.pay.return', ['order' => $order->id, 'session_id' => 'cs_test_order_777']))
        ->assertRedirect(route('orders.show', $order));

    expect($order->fresh()?->status)->toBe(OrderStatus::InProgress);
});

test('seller stripe connect express onboarding and automated admin stripe transfer payout with atomic failure rollback', function () {
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);
    $creds = activateStripeVault('stripe_live', connectPayouts: true);

    $feeSchedule = PlatformSetting::feeSchedule();
    $feeSchedule['clearance_days'] = 0;
    PlatformSetting::setValue('fee_schedule', $feeSchedule);

    $admin = User::query()->where('email', 'superadmin@mitlance.com')->firstOrFail();
    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();
    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $category = Category::query()->where('level', 1)->firstOrFail();

    if (! SellerProfile::query()->where('user_id', $seller->id)->exists()) {
        SellerProfile::query()->create([
            'user_id' => $seller->id,
            'display_name' => $seller->name,
            'tagline' => 'Verified Partner',
            'onboarding_step' => 4,
        ])->forceFill(['onboarding_completed_at' => now()])->save();
    }

    if (! $seller->hasApprovedKyc()) {
        $kyc = KycVerification::query()->create([
            'user_id' => $seller->id,
            'document_type' => KycDocumentType::Passport,
            'document_number_last4' => '7788',
            'document_number_encrypted' => 'US-7788',
            'country_code' => 'US',
            'front_path' => 'kyc/f.txt',
            'selfie_path' => 'kyc/s.txt',
        ]);
        $kyc->forceFill(['status' => KycStatus::Approved, 'reviewed_at' => now()])->save();
    }

    // Complete an order so seller has $80.00 available to withdraw
    $gig = Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $category->id,
        'title' => 'I will architect fintech Stripe Connect payouts',
        'min_price_cents' => 10000,
    ]);
    $fees = app(OrderFeeCalculator::class)->calculate(10000, 0, 3);
    $order = Order::query()->create([
        'order_number' => Order::generateOrderNumber(),
        'gig_id' => $gig->id,
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'gig_title' => $gig->title,
        'package_tier' => GigPackageTier::Basic,
        'package_name' => 'Basic',
        'package_description' => 'Core delivery',
        'delivery_days' => 3,
        'revisions_allowed' => 2,
        'unit_price_cents' => 10000,
        'extras_cents' => 0,
        'subtotal_cents' => $fees['subtotal_cents'],
        'buyer_fee_cents' => $fees['buyer_fee_cents'],
        'seller_commission_cents' => $fees['seller_commission_cents'],
        'seller_net_cents' => $fees['seller_net_cents'],
        'total_cents' => $fees['total_cents'],
        'currency' => 'USD',
        'status' => OrderStatus::PendingPayment,
    ]);
    $pay = Payment::query()->create([
        'order_id' => $order->id,
        'purpose' => 'order',
        'buyer_id' => $buyer->id,
        'gateway' => 'stripe',
        'idempotency_key' => 'ord_'.$order->id.'_'.Str::uuid()->toString(),
        'amount_cents' => $fees['total_cents'],
        'currency' => 'USD',
        'status' => PaymentStatus::Pending,
    ]);
    $order = app(CaptureOrderPaymentAction::class)->execute($order, $pay, 'pi_live_order_connect');
    $order->forceFill(['status' => OrderStatus::Delivered, 'delivered_at' => now()])->save();
    app(CompleteOrderAction::class)->execute($order, $buyer->id);

    // 1. Seller launches official Stripe Connect Express onboarding
    Http::fake([
        'https://api.stripe.com/v1/accounts' => Http::response([
            'id' => 'acct_1SellerExpress99',
            'payouts_enabled' => false,
            'details_submitted' => false,
        ], 200),
        'https://api.stripe.com/v1/account_links' => Http::response([
            'url' => 'https://connect.stripe.com/setup/e/acct_1SellerExpress99',
        ], 200),
        'https://api.stripe.com/v1/accounts/acct_1SellerExpress99' => Http::response([
            'id' => 'acct_1SellerExpress99',
            'payouts_enabled' => true,
            'charges_enabled' => true,
            'details_submitted' => true,
            'country' => 'US',
        ], 200),
        'https://api.stripe.com/v1/transfers' => Http::sequence()
            ->push(['error' => ['message' => 'Insufficient funds in Stripe platform balance']], 402)
            ->push(['id' => 'tr_1LivePayoutTransfer888', 'amount' => 5000, 'currency' => 'usd'], 200),
    ]);

    $this->actingAs($seller)
        ->post(route('seller.payout-methods.stripe.connect'))
        ->assertRedirect('https://connect.stripe.com/setup/e/acct_1SellerExpress99');

    /** @var PayoutMethod $connectMethod */
    $connectMethod = PayoutMethod::query()
        ->where('user_id', $seller->id)
        ->where('type', PayoutMethodType::StripeConnect->value)
        ->latest('id')
        ->firstOrFail();

    expect($connectMethod->is_verified)->toBeFalse()
        ->and($connectMethod->details_encrypted['stripe_account_id'])->toBe('acct_1SellerExpress99');

    // 2. Seller returns from Stripe onboarding -> server-to-server check marks payout method verified
    $this->actingAs($seller)
        ->get(route('seller.payout-methods.stripe.return'))
        ->assertRedirect(route('seller.earnings.index'));

    expect($connectMethod->fresh()?->is_verified)->toBeTrue();

    // 3. Seller requests $50 withdrawal to verified Stripe Connect Express account
    $this->actingAs($seller)
        ->post(route('seller.withdrawals.store'), [
            'payout_method_id' => $connectMethod->id,
            'amount_dollars' => 50,
            'seller_note' => 'Automated Stripe Connect payout',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $withdrawal = Withdrawal::query()->where('user_id', $seller->id)->latest('id')->firstOrFail();

    // 4. First Approve attempt hits mocked 402 Stripe balance error -> atomic rollback, status stays Pending!
    $this->actingAs($admin)
        ->post(route('admin.withdrawals.approve', $withdrawal->id))
        ->assertSessionHasErrors('withdrawal');

    expect($withdrawal->fresh()?->status)->toBe(WithdrawalStatus::Pending)
        ->and($withdrawal->fresh()?->provider_reference)->toBeNull();

    // 5. Second Approve attempt succeeds -> real Stripe Transfer tr_1LivePayoutTransfer888 recorded!
    $this->actingAs($admin)
        ->post(route('admin.withdrawals.approve', $withdrawal->id))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $withdrawal->refresh();
    expect($withdrawal->status)->toBe(WithdrawalStatus::Paid)
        ->and($withdrawal->provider_reference)->toBe('tr_1LivePayoutTransfer888')
        ->and(AuditLog::query()->where('action', 'withdrawal.stripe_transfer_paid')->exists())->toBeTrue();

    Http::assertSent(function (HttpClientRequest $req) use ($withdrawal): bool {
        return $req->url() === 'https://api.stripe.com/v1/transfers'
            && $req->hasHeader('Idempotency-Key', 'wd_'.$withdrawal->id)
            && $req['destination'] === 'acct_1SellerExpress99'
            && (int) $req['amount'] === 5000;
    });

    // 6. account.updated webhook keeps Connect verification status synchronized
    $acctPayload = json_encode([
        'id' => 'evt_acct_updated_001',
        'type' => 'account.updated',
        'data' => [
            'object' => [
                'id' => 'acct_1SellerExpress99',
                'payouts_enabled' => false,
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => signStripeWebhook($acctPayload, $creds['wh']),
        'CONTENT_TYPE' => 'application/json',
    ], $acctPayload)->assertOk()->assertJson(['status' => 'processed']);

    expect($connectMethod->fresh()?->is_verified)->toBeFalse();

    // Global double-entry zero-sum invariant holds strictly
    $debits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Debit->value)->sum('amount_cents');
    $credits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Credit->value)->sum('amount_cents');
    expect($debits)->toBeGreaterThan(0)->and($debits)->toBe($credits);
});
