<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Enums\PayoutMethodType;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PayoutMethod;
use App\Models\PlatformSetting;
use App\Models\StripeWebhookEvent;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Payments\StripePaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class StripeGatewayController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $stripePaymentsQuery = Payment::query()->where('gateway', 'stripe');

        $stats = [
            'verified_volume_cents' => (int) (clone $stripePaymentsQuery)
                ->where('status', PaymentStatus::Succeeded->value)
                ->sum('amount_cents'),
            'captured_count' => (clone $stripePaymentsQuery)
                ->where('status', PaymentStatus::Succeeded->value)
                ->count(),
            'pending_count' => (clone $stripePaymentsQuery)
                ->where('status', PaymentStatus::Pending->value)
                ->count(),
            'failed_count' => (clone $stripePaymentsQuery)
                ->where('status', PaymentStatus::Failed->value)
                ->count(),
            'webhooks_processed' => StripeWebhookEvent::query()->where('status', 'processed')->count(),
            'webhooks_failed' => StripeWebhookEvent::query()->where('status', 'failed')->count(),
            'verified_connect_sellers' => PayoutMethod::query()
                ->where('type', PayoutMethodType::StripeConnect->value)
                ->where('is_verified', true)
                ->count(),
        ];

        $recentPayments = Payment::query()
            ->where('gateway', 'stripe')
            ->with(['buyer:id,name,username,email', 'order:id,order_number'])
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (Payment $p) => [
                'id' => $p->id,
                'purpose' => $p->purpose,
                'order_number' => $p->order?->order_number,
                'buyer_name' => $p->buyer->name,
                'buyer_username' => $p->buyer->username,
                'buyer_email' => $p->buyer->email,
                'amount_cents' => $p->amount_cents,
                'refunded_cents' => $p->refunded_cents,
                'currency' => $p->currency,
                'status' => $p->status->value,
                'status_label' => $p->status->label(),
                'provider_payment_id' => $p->provider_payment_id,
                'provider_session_id' => $p->provider_session_id,
                'paid_at' => $p->paid_at?->toIso8601String(),
                'created_at' => $p->created_at?->toIso8601String(),
            ])
            ->values();

        $recentWebhooks = StripeWebhookEvent::query()
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (StripeWebhookEvent $ev) => [
                'id' => $ev->id,
                'event_id' => $ev->event_id,
                'event_type' => $ev->event_type,
                'status' => $ev->status,
                'payment_id' => $ev->payment_id,
                'summary' => $ev->summary,
                'error_message' => $ev->error_message,
                'processed_at' => $ev->processed_at?->toIso8601String(),
                'created_at' => $ev->created_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('admin/payments/index', [
            'stripe' => PlatformSetting::safeStripeSettings(),
            'webhookUrl' => route('webhooks.stripe'),
            'requiredWebhookEvents' => [
                ['name' => 'checkout.session.completed', 'purpose' => 'Verifies and credits Orders, Bidcoin Packs, and Connects Bundles'],
                ['name' => 'checkout.session.async_payment_succeeded', 'purpose' => 'Credits delayed bank/SEPA payments only after settlement'],
                ['name' => 'checkout.session.expired', 'purpose' => 'Marks abandoned Stripe Checkout sessions as failed'],
                ['name' => 'payment_intent.payment_failed', 'purpose' => 'Records declined cards without crediting wallets'],
                ['name' => 'charge.refunded', 'purpose' => 'Synchronizes Stripe dashboard refunds into Mitlance payments'],
                ['name' => 'account.updated', 'purpose' => 'Updates seller Stripe Connect Express payout verification status'],
            ],
            'stats' => $stats,
            'recentPayments' => $recentPayments,
            'recentWebhooks' => $recentWebhooks,
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $existing = PlatformSetting::stripeSettings();

        $data = $request->validate([
            'mode' => ['required', 'string', Rule::in(['sandbox', 'stripe_test', 'stripe_live'])],
            'publishable_key' => ['nullable', 'string', 'max:255'],
            'secret_key' => ['nullable', 'string', 'max:255'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'clear_secret_key' => ['sometimes', 'boolean'],
            'clear_webhook_secret' => ['sometimes', 'boolean'],
            'statement_descriptor' => ['nullable', 'string', 'max:22'],
            'connect_payouts_enabled' => ['required', 'boolean'],
            'connect_default_country' => ['required', 'string', 'size:2', 'alpha'],
        ]);

        $mode = (string) $data['mode'];
        $publishableKey = is_string($data['publishable_key'] ?? null) && trim($data['publishable_key']) !== ''
            ? trim($data['publishable_key'])
            : null;
        $plainSecret = is_string($data['secret_key'] ?? null) ? trim($data['secret_key']) : '';
        $plainWebhook = is_string($data['webhook_secret'] ?? null) ? trim($data['webhook_secret']) : '';
        $clearSecret = (bool) ($data['clear_secret_key'] ?? false);
        $clearWebhook = (bool) ($data['clear_webhook_secret'] ?? false);

        // Resolve encrypted secret key
        $secretEncrypted = $existing['secret_key_encrypted'];
        if ($clearSecret) {
            $secretEncrypted = null;
        } elseif ($plainSecret !== '') {
            $secretEncrypted = Crypt::encryptString($plainSecret);
        }

        // Resolve encrypted webhook signing secret
        $webhookEncrypted = $existing['webhook_secret_encrypted'];
        if ($clearWebhook) {
            $webhookEncrypted = null;
        } elseif ($plainWebhook !== '') {
            if (! str_starts_with($plainWebhook, 'whsec_')) {
                throw ValidationException::withMessages([
                    'webhook_secret' => __('Stripe Webhook Signing Secret must start with whsec_.'),
                ]);
            }
            $webhookEncrypted = Crypt::encryptString($plainWebhook);
        }

        // Resolve effective plaintext secret solely for prefix validation (never logged or returned)
        $effectiveSecret = $plainSecret !== ''
            ? $plainSecret
            : (! $clearSecret ? PlatformSetting::decryptedStripeSecret() : null);

        if ($mode === 'stripe_test') {
            if ($effectiveSecret === null || (! str_starts_with($effectiveSecret, 'sk_test_') && ! str_starts_with($effectiveSecret, 'rk_test_'))) {
                throw ValidationException::withMessages([
                    'secret_key' => __('Stripe Test Mode requires a valid test secret key starting with sk_test_ or rk_test_.'),
                ]);
            }
            if ($publishableKey !== null && ! str_starts_with($publishableKey, 'pk_test_')) {
                throw ValidationException::withMessages([
                    'publishable_key' => __('Stripe Test Mode requires a publishable key starting with pk_test_.'),
                ]);
            }
        }

        if ($mode === 'stripe_live') {
            if ($effectiveSecret === null || (! str_starts_with($effectiveSecret, 'sk_live_') && ! str_starts_with($effectiveSecret, 'rk_live_'))) {
                throw ValidationException::withMessages([
                    'secret_key' => __('Stripe Live Production Mode requires a live secret key starting with sk_live_ or rk_live_.'),
                ]);
            }
            if ($publishableKey !== null && ! str_starts_with($publishableKey, 'pk_live_')) {
                throw ValidationException::withMessages([
                    'publishable_key' => __('Stripe Live Production Mode requires a live publishable key starting with pk_live_.'),
                ]);
            }
        }

        $cleanDescriptor = strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', (string) ($data['statement_descriptor'] ?? 'MITLANCE')) ?? '');
        $descriptor = $cleanDescriptor !== '' ? substr($cleanDescriptor, 0, 22) : 'MITLANCE';

        PlatformSetting::setValue('stripe_settings', [
            'mode' => $mode,
            'publishable_key' => $publishableKey,
            'secret_key_encrypted' => $secretEncrypted,
            'webhook_secret_encrypted' => $webhookEncrypted,
            'statement_descriptor' => $descriptor,
            'connect_payouts_enabled' => (bool) $data['connect_payouts_enabled'],
            'connect_default_country' => strtoupper((string) $data['connect_default_country']),
            'last_verified_at' => $plainSecret !== '' || $clearSecret ? null : $existing['last_verified_at'],
            'last_verified_account_id' => $plainSecret !== '' || $clearSecret ? null : $existing['last_verified_account_id'],
        ]);

        // Also sync legacy payment_gateways flags so any existing consumers stay consistent
        $legacyGateways = PlatformSetting::paymentGatewaySettings();
        PlatformSetting::setValue('payment_gateways', [
            ...$legacyGateways,
            'stripe_enabled' => $mode !== 'sandbox',
            'sandbox_enabled' => $mode === 'sandbox',
        ]);

        // Strictly redacted audit metadata — NEVER log secrets
        $audit->log(
            action: 'stripe.settings_updated',
            summary: "Super Admin updated Stripe gateway mode to [{$mode}] (Connect payouts: ".($data['connect_payouts_enabled'] ? 'ON' : 'OFF').')',
            actor: $actor,
            metadata: [
                'mode' => $mode,
                'has_publishable_key' => $publishableKey !== null,
                'secret_key_updated' => $plainSecret !== '',
                'secret_key_cleared' => $clearSecret,
                'webhook_secret_updated' => $plainWebhook !== '',
                'webhook_secret_cleared' => $clearWebhook,
                'connect_payouts_enabled' => (bool) $data['connect_payouts_enabled'],
                'statement_descriptor' => $descriptor,
            ],
        );

        return back()->with('success', __('Stripe payment gateway settings saved and encrypted cleanly.'));
    }

    public function testConnection(
        Request $request,
        StripePaymentGateway $stripe,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        try {
            $info = $stripe->testConnection();
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $current = PlatformSetting::stripeSettings();
        $verifiedAt = CarbonImmutable::now()->toIso8601String();
        PlatformSetting::setValue('stripe_settings', [
            ...$current,
            'last_verified_at' => $verifiedAt,
            'last_verified_account_id' => $info['account_id'],
        ]);

        $audit->log(
            action: 'stripe.connection_verified',
            summary: "Verified Stripe account {$info['account_id']} (".($info['livemode'] ? 'LIVE' : 'TEST').')',
            actor: $actor,
            metadata: [
                'account_id' => $info['account_id'],
                'livemode' => $info['livemode'],
                'charges_enabled' => $info['charges_enabled'],
                'payouts_enabled' => $info['payouts_enabled'],
            ],
        );

        return response()->json([
            'ok' => true,
            'verified_at' => $verifiedAt,
            'account' => $info,
        ]);
    }
}
