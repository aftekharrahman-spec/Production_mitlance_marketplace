<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\PlatformSetting;
use App\Models\RegistrationEvent;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        return Inertia::render('admin/settings/index', [
            'settings' => [
                'site_settings' => PlatformSetting::siteSettings(),
                'seo_settings' => PlatformSetting::seoSettings(),
                'fee_schedule' => PlatformSetting::feeSchedule(),
                'gig_publish_rules' => PlatformSetting::gigPublishRules(),
                'connects_rules' => PlatformSetting::connectsRules(),
                'withdrawal_rules' => PlatformSetting::withdrawalRules(),
                'payment_gateways' => PlatformSetting::paymentGatewaySettings(),
                'feature_flags' => PlatformSetting::featureFlags(),
                'analytics_settings' => PlatformSetting::analyticsSettings(),
                'auth_settings' => PlatformSetting::safeAuthSettings(),
            ],
            'googleRedirectUri' => route('auth.google.callback'),
            'registrationStats' => [
                'total_completed' => RegistrationEvent::query()->where('status', 'completed')->count(),
                'google_signups' => RegistrationEvent::query()->where('status', 'completed')->where('provider', 'google')->count(),
                'referral_signups' => RegistrationEvent::query()->where('status', 'completed')->whereNotNull('referred_by_user_id')->count(),
                'blocked_attempts' => RegistrationEvent::query()->whereIn('status', ['blocked_domain', 'blocked_disabled'])->count(),
                'recent_events' => RegistrationEvent::query()
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get()
                    ->map(fn (RegistrationEvent $ev): array => [
                        'id' => $ev->id,
                        'email' => $ev->email,
                        'username' => $ev->username,
                        'intent' => $ev->intent,
                        'provider' => $ev->provider,
                        'country_code' => $ev->country_code,
                        'status' => $ev->status,
                        'created_at' => $ev->created_at?->toIso8601String(),
                    ])
                    ->values(),
            ],
            'currencies' => Currency::query()
                ->orderByDesc('is_base')
                ->orderBy('code')
                ->get()
                ->map(fn (Currency $c) => [
                    'code' => $c->code,
                    'name' => $c->name,
                    'symbol' => $c->symbol,
                    'rate_from_usd' => $c->rate_from_usd,
                    'decimal_places' => $c->decimal_places,
                    'is_base' => $c->is_base,
                    'is_active' => $c->is_active,
                    'rate_updated_at' => $c->rate_updated_at?->toIso8601String(),
                ])
                ->values(),
        ]);
    }

    public function updateGroup(Request $request, string $group, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $validated = match ($group) {
            'site_settings' => $request->validate([
                'site_name' => ['required', 'string', 'min:2', 'max:80'],
                'support_email' => ['required', 'email', 'max:120'],
                'footer_tagline' => ['required', 'string', 'max:200'],
                'maintenance_mode' => ['required', 'boolean'],
                'allow_new_registrations' => ['required', 'boolean'],
                'require_email_verification' => ['sometimes', 'boolean'],
            ]),
            'seo_settings' => $this->validateSeoSettings($request),
            'fee_schedule' => $request->validate([
                'buyer_fee_percent' => ['required', 'numeric', 'min:0', 'max:25'],
                'buyer_small_order_fee_cents' => ['required', 'integer', 'min:0', 'max:5000'],
                'buyer_small_order_threshold_cents' => ['required', 'integer', 'min:0', 'max:100000'],
                'seller_commission_percent' => ['required', 'numeric', 'min:0', 'max:50'],
                'clearance_days' => ['required', 'integer', 'min:0', 'max:60'],
                'auto_complete_days' => ['required', 'integer', 'min:1', 'max:30'],
            ]),
            'gig_publish_rules' => $request->validate([
                'require_email' => ['required', 'boolean'],
                'require_phone' => ['required', 'boolean'],
                'require_kyc' => ['required', 'boolean'],
                'require_tax' => ['required', 'boolean'],
                'auto_approve_trusted_sellers' => ['required', 'boolean'],
            ]),
            'connects_rules' => $request->validate([
                'welcome_grant' => ['required', 'integer', 'min:0', 'max:500'],
                'small_job_connects' => ['required', 'integer', 'min:0', 'max:50'],
                'medium_job_connects' => ['required', 'integer', 'min:0', 'max:50'],
                'large_job_connects' => ['required', 'integer', 'min:0', 'max:50'],
                'refund_on_closed_job' => ['required', 'boolean'],
            ]),
            'withdrawal_rules' => $request->validate([
                'min_withdrawal_cents' => ['required', 'integer', 'min:100', 'max:500000'],
                'max_withdrawal_cents' => ['required', 'integer', 'min:5000', 'max:50000000'],
                'payout_fee_cents' => ['required', 'integer', 'min:0', 'max:10000'],
                'require_kyc_approved' => ['required', 'boolean'],
            ]),
            'payment_gateways' => $request->validate([
                'stripe_enabled' => ['required', 'boolean'],
                'sandbox_enabled' => ['required', 'boolean'],
                'paypal_enabled' => ['required', 'boolean'],
                'auto_issue_invoices' => ['required', 'boolean'],
            ]),
            'feature_flags' => $request->validate([
                'jobs_marketplace_enabled' => ['required', 'boolean'],
                'custom_offers_enabled' => ['required', 'boolean'],
                'live_chat_enabled' => ['required', 'boolean'],
                'multi_currency_enabled' => ['required', 'boolean'],
            ]),
            'analytics_settings' => $this->validateAnalyticsSettings($request),
            'auth_settings' => $this->validateAuthSettings($request),
            default => abort(404),
        };

        PlatformSetting::setValue($group, $validated);

        $audit->log(
            action: 'settings.updated',
            summary: "Updated platform configuration group \"{$group}\"",
            actor: $actor,
            metadata: ['group' => $group, 'values' => $validated],
        );

        return back()->with('success', __("Saved {$group} configuration."));
    }

    public function storeCurrency(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'size:3', 'alpha', Rule::unique('currencies', 'code')],
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'symbol' => ['required', 'string', 'min:1', 'max:8'],
            'rate_from_usd' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'decimal_places' => ['required', 'integer', 'min:0', 'max:4'],
        ]);

        $code = strtoupper((string) $data['code']);

        $currency = Currency::query()->create([
            'code' => $code,
            'name' => trim((string) $data['name']),
            'symbol' => trim((string) $data['symbol']),
            'rate_from_usd' => (float) $data['rate_from_usd'],
            'decimal_places' => (int) $data['decimal_places'],
            'is_base' => false,
            'is_active' => true,
            'rate_updated_at' => CarbonImmutable::now(),
        ]);

        Cache::forget('currencies.active');

        $audit->log(
            action: 'currency.created',
            summary: "Added currency {$currency->code} (rate {$currency->rate_from_usd})",
            actor: $actor,
            metadata: ['code' => $currency->code, 'rate_from_usd' => $currency->rate_from_usd],
        );

        return back()->with('success', __("Added currency {$currency->code}."));
    }

    public function updateCurrency(Request $request, string $code, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $currency = Currency::query()->findOrFail(strtoupper($code));

        $data = $request->validate([
            'rate_from_usd' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'is_active' => ['required', 'boolean'],
        ]);

        if ($currency->is_base && ! (bool) $data['is_active']) {
            return back()->with('error', __('Base settlement currency USD cannot be deactivated.'));
        }

        $currency->forceFill([
            'rate_from_usd' => $currency->is_base ? 1.0 : (float) $data['rate_from_usd'],
            'is_active' => $currency->is_base ? true : (bool) $data['is_active'],
            'rate_updated_at' => CarbonImmutable::now(),
        ])->save();

        Cache::forget('currencies.active');

        $audit->log(
            action: 'currency.updated',
            summary: "Updated {$currency->code} FX rate to {$currency->rate_from_usd}",
            actor: $actor,
            metadata: ['code' => $currency->code, 'rate_from_usd' => $currency->rate_from_usd, 'is_active' => $currency->is_active],
        );

        return back()->with('success', __("Currency {$currency->code} updated."));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSeoSettings(Request $request): array
    {
        $existing = PlatformSetting::seoSettings();

        $googleMeta = PlatformSetting::extractVerificationToken(
            is_string($request->input('google_site_verification')) ? $request->input('google_site_verification') : null
        );
        $googleHtmlFile = PlatformSetting::normalizeGoogleHtmlFile(
            is_string($request->input('google_html_verification_file')) ? $request->input('google_html_verification_file') : null
        );
        $bingMeta = PlatformSetting::extractVerificationToken(
            is_string($request->input('bing_site_verification')) ? $request->input('bing_site_verification') : null
        );
        $yandexMeta = PlatformSetting::extractVerificationToken(
            is_string($request->input('yandex_site_verification')) ? $request->input('yandex_site_verification') : null
        );

        $request->merge([
            'default_meta_keywords' => $request->input('default_meta_keywords', $existing['default_meta_keywords']),
            'og_default_image' => $request->input('og_default_image', $existing['og_default_image']),
            'twitter_handle' => $request->input('twitter_handle', $existing['twitter_handle']),
            'google_site_verification' => $googleMeta,
            'google_html_verification_file' => $googleHtmlFile,
            'bing_site_verification' => $bingMeta,
            'yandex_site_verification' => $yandexMeta,
            'enable_structured_data' => $request->boolean('enable_structured_data', $existing['enable_structured_data']),
            'sitemap_include_gigs' => $request->boolean('sitemap_include_gigs', $existing['sitemap_include_gigs']),
            'sitemap_include_sellers' => $request->boolean('sitemap_include_sellers', $existing['sitemap_include_sellers']),
            'sitemap_include_jobs' => $request->boolean('sitemap_include_jobs', $existing['sitemap_include_jobs']),
            'sitemap_include_categories' => $request->boolean('sitemap_include_categories', $existing['sitemap_include_categories']),
        ]);

        return $request->validate([
            'default_meta_title' => ['required', 'string', 'min:5', 'max:120'],
            'default_meta_description' => ['required', 'string', 'min:10', 'max:255'],
            'default_meta_keywords' => ['nullable', 'string', 'max:300'],
            'robots_index' => ['required', 'boolean'],
            'og_site_name' => ['required', 'string', 'max:80'],
            'og_default_image' => ['nullable', 'string', 'max:255'],
            'twitter_handle' => ['nullable', 'string', 'max:60'],
            'google_site_verification' => ['nullable', 'string', 'max:120'],
            'google_html_verification_file' => ['nullable', 'string', 'max:120'],
            'bing_site_verification' => ['nullable', 'string', 'max:120'],
            'yandex_site_verification' => ['nullable', 'string', 'max:120'],
            'enable_structured_data' => ['required', 'boolean'],
            'sitemap_include_gigs' => ['required', 'boolean'],
            'sitemap_include_sellers' => ['required', 'boolean'],
            'sitemap_include_jobs' => ['required', 'boolean'],
            'sitemap_include_categories' => ['required', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAnalyticsSettings(Request $request): array
    {
        $rawMeasurement = $request->input('measurement_id');
        $rawGtm = $request->input('gtm_container_id');

        $request->merge([
            'measurement_id' => is_string($rawMeasurement) && trim($rawMeasurement) !== '' ? strtoupper(trim($rawMeasurement)) : null,
            'gtm_container_id' => is_string($rawGtm) && trim($rawGtm) !== '' ? strtoupper(trim($rawGtm)) : null,
        ]);

        return $request->validate([
            'enabled' => ['required', 'boolean'],
            'measurement_id' => ['nullable', 'string', 'max:32', 'regex:/^(G-[A-Z0-9]{4,20}|UA-\d+-\d+)$/i'],
            'gtm_container_id' => ['nullable', 'string', 'max:32', 'regex:/^GTM-[A-Z0-9]{4,15}$/i'],
            'anonymize_ip' => ['required', 'boolean'],
            'require_cookie_consent' => ['required', 'boolean'],
            'exclude_staff_traffic' => ['required', 'boolean'],
            'track_spa_pageviews' => ['required', 'boolean'],
            'track_ecommerce_events' => ['required', 'boolean'],
            'track_user_role_dimension' => ['required', 'boolean'],
            'debug_mode' => ['required', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAuthSettings(Request $request): array
    {
        $existing = PlatformSetting::authSettings();

        $data = $request->validate([
            'google_oauth_enabled' => ['required', 'boolean'],
            'google_client_id' => ['nullable', 'string', 'max:255'],
            'google_client_secret' => ['nullable', 'string', 'max:255'],
            'clear_google_secret' => ['sometimes', 'boolean'],
            'referral_program_enabled' => ['required', 'boolean'],
            'referral_referrer_bonus_connects' => ['required', 'integer', 'min:0', 'max:200'],
            'referral_referee_bonus_connects' => ['required', 'integer', 'min:0', 'max:200'],
            'require_terms_acceptance' => ['required', 'boolean'],
            'blocked_email_domains' => ['nullable', 'string', 'max:2000'],
            'default_country_code' => ['required', 'string', 'size:2', 'alpha'],
        ]);

        $plainSecret = is_string($data['google_client_secret'] ?? null) ? trim($data['google_client_secret']) : '';
        $clearSecret = (bool) ($data['clear_google_secret'] ?? false);

        $encryptedSecret = $existing['google_client_secret_encrypted'];
        if ($clearSecret) {
            $encryptedSecret = null;
        } elseif ($plainSecret !== '') {
            $encryptedSecret = Crypt::encryptString($plainSecret);
        }

        $clientId = is_string($data['google_client_id'] ?? null) && trim($data['google_client_id']) !== ''
            ? trim($data['google_client_id'])
            : null;

        return [
            'google_oauth_enabled' => (bool) $data['google_oauth_enabled'],
            'google_client_id' => $clientId,
            'google_client_secret_encrypted' => $encryptedSecret,
            'referral_program_enabled' => (bool) $data['referral_program_enabled'],
            'referral_referrer_bonus_connects' => (int) $data['referral_referrer_bonus_connects'],
            'referral_referee_bonus_connects' => (int) $data['referral_referee_bonus_connects'],
            'require_terms_acceptance' => (bool) $data['require_terms_acceptance'],
            'blocked_email_domains' => trim((string) ($data['blocked_email_domains'] ?? '')),
            'default_country_code' => strtoupper((string) $data['default_country_code']),
        ];
    }
}
