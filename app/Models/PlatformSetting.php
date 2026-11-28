<?php

namespace App\Models;

use App\Services\Cache\MarketplaceCacheService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * @property string $key
 * @property mixed $value
 */
class PlatformSetting extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $all = Cache::remember('platform_settings.all', 3600, function () {
            return self::query()->pluck('value', 'key')->all();
        });

        return $all[$key] ?? $default;
    }

    public static function setValue(string $key, mixed $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('platform_settings.all');
        app(MarketplaceCacheService::class)->bumpMarketplaceCatalog();
    }

    /**
     * @return array{require_email: bool, require_phone: bool, require_kyc: bool, require_tax: bool, auto_approve_trusted_sellers: bool}
     */
    public static function gigPublishRules(): array
    {
        $configured = self::getValue('gig_publish_rules', []);

        return array_merge([
            'require_email' => true,
            'require_phone' => true,
            'require_kyc' => true,
            'require_tax' => true,
            'auto_approve_trusted_sellers' => false,
        ], is_array($configured) ? $configured : []);
    }

    /**
     * @return array{buyer_fee_percent: float, buyer_small_order_fee_cents: int, buyer_small_order_threshold_cents: int, seller_commission_percent: float, clearance_days: int, auto_complete_days: int}
     */
    public static function feeSchedule(): array
    {
        $configured = self::getValue('fee_schedule', []);

        $merged = array_merge([
            'buyer_fee_percent' => 5.0,
            'buyer_small_order_fee_cents' => 200,
            'buyer_small_order_threshold_cents' => 10000,
            'seller_commission_percent' => 20.0,
            'clearance_days' => 14,
            'auto_complete_days' => 3,
        ], is_array($configured) ? $configured : []);

        return [
            'buyer_fee_percent' => (float) $merged['buyer_fee_percent'],
            'buyer_small_order_fee_cents' => (int) $merged['buyer_small_order_fee_cents'],
            'buyer_small_order_threshold_cents' => (int) $merged['buyer_small_order_threshold_cents'],
            'seller_commission_percent' => (float) $merged['seller_commission_percent'],
            'clearance_days' => (int) $merged['clearance_days'],
            'auto_complete_days' => (int) $merged['auto_complete_days'],
        ];
    }

    /**
     * @return array{welcome_grant: int, small_job_connects: int, medium_job_connects: int, large_job_connects: int, refund_on_closed_job: bool}
     */
    public static function connectsRules(): array
    {
        $configured = self::getValue('connects_rules', []);

        return array_merge([
            'welcome_grant' => 60,
            'small_job_connects' => 2,
            'medium_job_connects' => 4,
            'large_job_connects' => 6,
            'refund_on_closed_job' => true,
        ], is_array($configured) ? $configured : []);
    }

    /**
     * @return array{min_withdrawal_cents: int, max_withdrawal_cents: int, payout_fee_cents: int, require_kyc_approved: bool}
     */
    public static function withdrawalRules(): array
    {
        $configured = self::getValue('withdrawal_rules', []);

        return array_merge([
            'min_withdrawal_cents' => 2000,
            'max_withdrawal_cents' => 1000000,
            'payout_fee_cents' => 0,
            'require_kyc_approved' => true,
        ], is_array($configured) ? $configured : []);
    }

    /**
     * Configurable thresholds for automatic seller level promotion/demotion.
     *
     * @return array<string, array{min_orders: int, min_earnings_cents: int, min_rating: float, min_reviews: int, min_completion_rate: float, min_on_time_rate: float}>
     */
    public static function sellerLevelRules(): array
    {
        $configured = self::getValue('seller_level_rules', []);

        $defaults = [
            'level_1' => [
                'min_orders' => 3,
                'min_earnings_cents' => 25000,
                'min_rating' => 4.2,
                'min_reviews' => 1,
                'min_completion_rate' => 85.0,
                'min_on_time_rate' => 85.0,
            ],
            'level_2' => [
                'min_orders' => 10,
                'min_earnings_cents' => 200000,
                'min_rating' => 4.5,
                'min_reviews' => 3,
                'min_completion_rate' => 90.0,
                'min_on_time_rate' => 90.0,
            ],
            'top_rated' => [
                'min_orders' => 20,
                'min_earnings_cents' => 1000000,
                'min_rating' => 4.7,
                'min_reviews' => 5,
                'min_completion_rate' => 95.0,
                'min_on_time_rate' => 95.0,
            ],
        ];

        if (! is_array($configured)) {
            return $defaults;
        }

        return array_replace_recursive($defaults, $configured);
    }

    /**
     * Configurable SLA response and resolution deadlines (in hours) per ticket priority.
     *
     * @return array<string, array{first_response_hours: int, resolution_hours: int}>
     */
    public static function supportSlaRules(): array
    {
        $configured = self::getValue('support_sla_rules', []);

        $defaults = [
            'urgent' => ['first_response_hours' => 2, 'resolution_hours' => 12],
            'high' => ['first_response_hours' => 4, 'resolution_hours' => 24],
            'normal' => ['first_response_hours' => 12, 'resolution_hours' => 72],
            'low' => ['first_response_hours' => 24, 'resolution_hours' => 120],
        ];

        if (! is_array($configured)) {
            return $defaults;
        }

        return array_replace_recursive($defaults, $configured);
    }

    /**
     * @return array{site_name: string, support_email: string, footer_tagline: string, maintenance_mode: bool, allow_new_registrations: bool, require_email_verification: bool}
     */
    public static function siteSettings(): array
    {
        $configured = self::getValue('site_settings', []);

        return array_merge([
            'site_name' => 'Mitlance Marketplace',
            'support_email' => 'support@mitlance.com',
            'footer_tagline' => 'Connect. Collaborate. Create. — Escrow-protected global freelance marketplace.',
            'maintenance_mode' => false,
            'allow_new_registrations' => true,
            'require_email_verification' => true,
        ], is_array($configured) ? $configured : []);
    }

    /**
     * Determine whether real outbound email transport (Admin SMTP or external env mailer) is active.
     */
    public static function hasLiveEmailDelivery(): bool
    {
        $smtp = self::smtpSettings();
        if ($smtp['enabled'] && $smtp['driver'] !== 'log') {
            return true;
        }

        $envMailer = (string) config('mail.default', 'log');

        return ! in_array($envMailer, ['log', 'array'], true);
    }

    /**
     * Only require email link verification when both admin policy AND live email delivery are active.
     */
    public static function shouldVerifyEmailOnRegistration(): bool
    {
        $site = self::siteSettings();

        return $site['require_email_verification'] && self::hasLiveEmailDelivery();
    }

    /**
     * @return array{
     *     default_meta_title: string,
     *     default_meta_description: string,
     *     default_meta_keywords: string,
     *     robots_index: bool,
     *     og_site_name: string,
     *     og_default_image: string,
     *     twitter_handle: string|null,
     *     google_site_verification: string|null,
     *     google_html_verification_file: string|null,
     *     bing_site_verification: string|null,
     *     yandex_site_verification: string|null,
     *     enable_structured_data: bool,
     *     sitemap_include_gigs: bool,
     *     sitemap_include_sellers: bool,
     *     sitemap_include_jobs: bool,
     *     sitemap_include_categories: bool
     * }
     */
    public static function seoSettings(): array
    {
        $configured = self::getValue('seo_settings', []);
        $cfg = is_array($configured) ? $configured : [];

        return [
            'default_meta_title' => (string) ($cfg['default_meta_title'] ?? 'Mitlance — Connect. Collaborate. Create.'),
            'default_meta_description' => (string) ($cfg['default_meta_description'] ?? 'Hire vetted global freelancers across Gigs and milestone contracts on Mitlance, backed by double-entry escrow.'),
            'default_meta_keywords' => (string) ($cfg['default_meta_keywords'] ?? 'freelance marketplace, hire freelancers, productized gigs, milestone contracts, escrow marketplace, Mitlance'),
            'robots_index' => (bool) ($cfg['robots_index'] ?? true),
            'og_site_name' => (string) ($cfg['og_site_name'] ?? 'Mitlance'),
            'og_default_image' => (string) ($cfg['og_default_image'] ?? '/brand/mitlance-logo.jpg'),
            'twitter_handle' => isset($cfg['twitter_handle']) && is_string($cfg['twitter_handle']) && trim($cfg['twitter_handle']) !== ''
                ? trim($cfg['twitter_handle'])
                : '@mitlance',
            'google_site_verification' => self::extractVerificationToken(is_string($cfg['google_site_verification'] ?? null) ? $cfg['google_site_verification'] : null),
            'google_html_verification_file' => self::normalizeGoogleHtmlFile(is_string($cfg['google_html_verification_file'] ?? null) ? $cfg['google_html_verification_file'] : null),
            'bing_site_verification' => self::extractVerificationToken(is_string($cfg['bing_site_verification'] ?? null) ? $cfg['bing_site_verification'] : null),
            'yandex_site_verification' => self::extractVerificationToken(is_string($cfg['yandex_site_verification'] ?? null) ? $cfg['yandex_site_verification'] : null),
            'enable_structured_data' => (bool) ($cfg['enable_structured_data'] ?? true),
            'sitemap_include_gigs' => (bool) ($cfg['sitemap_include_gigs'] ?? true),
            'sitemap_include_sellers' => (bool) ($cfg['sitemap_include_sellers'] ?? true),
            'sitemap_include_jobs' => (bool) ($cfg['sitemap_include_jobs'] ?? true),
            'sitemap_include_categories' => (bool) ($cfg['sitemap_include_categories'] ?? true),
        ];
    }

    /**
     * Extract a clean verification token whether the admin pasted a raw token or a full <meta ... content="TOKEN"> tag.
     */
    public static function extractVerificationToken(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $trimmed, $m)) {
            $trimmed = trim($m[1]);
        }

        $sanitized = preg_replace('/[^a-zA-Z0-9_\-\.=]/', '', $trimmed) ?? '';

        return $sanitized !== '' ? $sanitized : null;
    }

    public static function normalizeGoogleHtmlFile(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = strtolower(trim($raw));
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/(google[a-z0-9_-]+)(?:\.html)?/i', $trimmed, $m)) {
            return strtolower($m[1]).'.html';
        }

        $clean = preg_replace('/[^a-z0-9_-]/', '', $trimmed) ?? '';

        return $clean !== '' ? 'google'.$clean.'.html' : null;
    }

    /**
     * @return array{stripe_enabled: bool, sandbox_enabled: bool, paypal_enabled: bool, auto_issue_invoices: bool}
     */
    public static function paymentGatewaySettings(): array
    {
        $configured = self::getValue('payment_gateways', []);

        return array_merge([
            'stripe_enabled' => true,
            'sandbox_enabled' => true,
            'paypal_enabled' => false,
            'auto_issue_invoices' => true,
        ], is_array($configured) ? $configured : []);
    }

    /**
     * @return array{jobs_marketplace_enabled: bool, custom_offers_enabled: bool, live_chat_enabled: bool, multi_currency_enabled: bool}
     */
    public static function featureFlags(): array
    {
        $configured = self::getValue('feature_flags', []);

        return array_merge([
            'jobs_marketplace_enabled' => true,
            'custom_offers_enabled' => true,
            'live_chat_enabled' => true,
            'multi_currency_enabled' => true,
        ], is_array($configured) ? $configured : []);
    }

    /**
     * @return array{
     *     enabled: bool,
     *     driver: string,
     *     host: string,
     *     port: int,
     *     encryption: string,
     *     username: string,
     *     password_encrypted: string|null,
     *     from_address: string,
     *     from_name: string,
     *     reply_to_address: string|null,
     *     reply_to_name: string|null,
     *     timeout_seconds: int,
     *     verify_peer: bool,
     *     global_email_enabled: bool,
     *     email_categories: array{messages: bool, orders: bool, offers: bool, announcements: bool}
     * }
     */
    public static function smtpSettings(): array
    {
        $configured = self::getValue('smtp_settings', []);
        $cfg = is_array($configured) ? $configured : [];

        $defaultCategories = [
            'messages' => true,
            'orders' => true,
            'offers' => true,
            'announcements' => true,
        ];
        $savedCategories = is_array($cfg['email_categories'] ?? null) ? $cfg['email_categories'] : [];

        return [
            'enabled' => (bool) ($cfg['enabled'] ?? false),
            'driver' => (string) ($cfg['driver'] ?? 'smtp'),
            'host' => (string) ($cfg['host'] ?? (config('mail.mailers.smtp.host') ?: '127.0.0.1')),
            'port' => (int) ($cfg['port'] ?? (config('mail.mailers.smtp.port') ?: 587)),
            'encryption' => (string) ($cfg['encryption'] ?? (config('mail.mailers.smtp.encryption') ?: 'tls')),
            'username' => (string) ($cfg['username'] ?? (config('mail.mailers.smtp.username') ?? '')),
            'password_encrypted' => is_string($cfg['password_encrypted'] ?? null) && $cfg['password_encrypted'] !== ''
                ? $cfg['password_encrypted']
                : null,
            'from_address' => (string) ($cfg['from_address'] ?? (config('mail.from.address') ?: 'hello@hirely.test')),
            'from_name' => (string) ($cfg['from_name'] ?? (config('mail.from.name') ?: 'Mitlance Marketplace')),
            'reply_to_address' => is_string($cfg['reply_to_address'] ?? null) && $cfg['reply_to_address'] !== ''
                ? $cfg['reply_to_address']
                : null,
            'reply_to_name' => is_string($cfg['reply_to_name'] ?? null) && $cfg['reply_to_name'] !== ''
                ? $cfg['reply_to_name']
                : null,
            'timeout_seconds' => max(5, min(60, (int) ($cfg['timeout_seconds'] ?? 15))),
            'verify_peer' => (bool) ($cfg['verify_peer'] ?? true),
            'global_email_enabled' => (bool) ($cfg['global_email_enabled'] ?? true),
            'email_categories' => [
                'messages' => (bool) ($savedCategories['messages'] ?? $defaultCategories['messages']),
                'orders' => (bool) ($savedCategories['orders'] ?? $defaultCategories['orders']),
                'offers' => (bool) ($savedCategories['offers'] ?? $defaultCategories['offers']),
                'announcements' => (bool) ($savedCategories['announcements'] ?? $defaultCategories['announcements']),
            ],
        ];
    }

    /**
     * Sanitized view of SMTP settings for Inertia/Admin props (never exposes encrypted secrets).
     *
     * @return array<string, mixed>
     */
    public static function safeSmtpSettings(): array
    {
        $raw = self::smtpSettings();
        $hasPassword = $raw['password_encrypted'] !== null;
        unset($raw['password_encrypted']);

        return [
            ...$raw,
            'has_password' => $hasPassword,
        ];
    }

    public static function decryptedSmtpPassword(): ?string
    {
        $encrypted = self::smtpSettings()['password_encrypted'];
        if (! $encrypted) {
            $envPassword = config('mail.mailers.smtp.password');

            return is_string($envPassword) && $envPassword !== '' ? $envPassword : null;
        }

        return self::decryptSecret($encrypted);
    }

    /**
     * @return array{
     *     enabled: bool,
     *     subject: string,
     *     vapid_public_key: string|null,
     *     vapid_private_key_encrypted: string|null,
     *     default_ttl_seconds: int,
     *     default_urgency: string,
     *     default_icon_url: string,
     *     default_badge_url: string,
     *     push_categories: array{messages: bool, orders: bool, offers: bool, announcements: bool}
     * }
     */
    public static function pushSettings(): array
    {
        $configured = self::getValue('push_settings', []);
        $cfg = is_array($configured) ? $configured : [];

        $defaultCategories = [
            'messages' => true,
            'orders' => true,
            'offers' => true,
            'announcements' => true,
        ];
        $savedCategories = is_array($cfg['push_categories'] ?? null) ? $cfg['push_categories'] : [];
        $urgency = $cfg['default_urgency'] ?? 'normal';

        return [
            'enabled' => (bool) ($cfg['enabled'] ?? false),
            'subject' => (string) ($cfg['subject'] ?? 'mailto:'.self::siteSettings()['support_email']),
            'vapid_public_key' => is_string($cfg['vapid_public_key'] ?? null) && $cfg['vapid_public_key'] !== ''
                ? $cfg['vapid_public_key']
                : null,
            'vapid_private_key_encrypted' => is_string($cfg['vapid_private_key_encrypted'] ?? null) && $cfg['vapid_private_key_encrypted'] !== ''
                ? $cfg['vapid_private_key_encrypted']
                : null,
            'default_ttl_seconds' => max(60, min(2419200, (int) ($cfg['default_ttl_seconds'] ?? 86400))),
            'default_urgency' => in_array($urgency, ['very-low', 'low', 'normal', 'high'], true)
                ? (string) $urgency
                : 'normal',
            'default_icon_url' => (string) ($cfg['default_icon_url'] ?? '/logo.svg'),
            'default_badge_url' => (string) ($cfg['default_badge_url'] ?? '/logo.svg'),
            'push_categories' => [
                'messages' => (bool) ($savedCategories['messages'] ?? $defaultCategories['messages']),
                'orders' => (bool) ($savedCategories['orders'] ?? $defaultCategories['orders']),
                'offers' => (bool) ($savedCategories['offers'] ?? $defaultCategories['offers']),
                'announcements' => (bool) ($savedCategories['announcements'] ?? $defaultCategories['announcements']),
            ],
        ];
    }

    /**
     * Sanitized view of Web Push settings for Inertia/Admin props.
     *
     * @return array<string, mixed>
     */
    public static function safePushSettings(): array
    {
        $raw = self::pushSettings();
        $hasPrivate = $raw['vapid_private_key_encrypted'] !== null;
        unset($raw['vapid_private_key_encrypted']);

        return [
            ...$raw,
            'has_vapid_keys' => $raw['vapid_public_key'] !== null && $hasPrivate,
        ];
    }

    public static function decryptedVapidPrivateKey(): ?string
    {
        $encrypted = self::pushSettings()['vapid_private_key_encrypted'];

        return $encrypted ? self::decryptSecret($encrypted) : null;
    }

    /**
     * Fiverr-style Gig Ranking Engine weights and tuning parameters.
     *
     * @return array{
     *     rating_weight: float,
     *     reliability_weight: float,
     *     conversion_weight: float,
     *     authority_weight: float,
     *     quality_weight: float,
     *     freshness_weight: float,
     *     bayesian_prior_weight: float,
     *     bayesian_prior_mean: float,
     *     honeymoon_days: int,
     *     online_boost: float,
     *     featured_boost: float
     * }
     */
    public static function gigRankingRules(): array
    {
        $configured = self::getValue('gig_ranking_rules', []);
        $cfg = is_array($configured) ? $configured : [];

        return [
            'rating_weight' => max(0.0, min(100.0, (float) ($cfg['rating_weight'] ?? 25.0))),
            'reliability_weight' => max(0.0, min(100.0, (float) ($cfg['reliability_weight'] ?? 20.0))),
            'conversion_weight' => max(0.0, min(100.0, (float) ($cfg['conversion_weight'] ?? 20.0))),
            'authority_weight' => max(0.0, min(100.0, (float) ($cfg['authority_weight'] ?? 15.0))),
            'quality_weight' => max(0.0, min(100.0, (float) ($cfg['quality_weight'] ?? 10.0))),
            'freshness_weight' => max(0.0, min(100.0, (float) ($cfg['freshness_weight'] ?? 10.0))),
            'bayesian_prior_weight' => max(1.0, min(50.0, (float) ($cfg['bayesian_prior_weight'] ?? 5.0))),
            'bayesian_prior_mean' => max(1.0, min(5.0, (float) ($cfg['bayesian_prior_mean'] ?? 4.3))),
            'honeymoon_days' => max(1, min(90, (int) ($cfg['honeymoon_days'] ?? 14))),
            'online_boost' => max(0.0, min(25.0, (float) ($cfg['online_boost'] ?? 5.0))),
            'featured_boost' => max(0.0, min(30.0, (float) ($cfg['featured_boost'] ?? 12.0))),
        ];
    }

    /**
     * Admin-manageable Google Analytics 4 (GA4), Google Tag Manager (GTM), Consent Mode v2, and E-Commerce telemetry settings.
     *
     * @return array{
     *     enabled: bool,
     *     measurement_id: string|null,
     *     gtm_container_id: string|null,
     *     anonymize_ip: bool,
     *     require_cookie_consent: bool,
     *     exclude_staff_traffic: bool,
     *     track_spa_pageviews: bool,
     *     track_ecommerce_events: bool,
     *     track_user_role_dimension: bool,
     *     debug_mode: bool
     * }
     */
    public static function analyticsSettings(): array
    {
        $configured = self::getValue('analytics_settings', []);
        $cfg = is_array($configured) ? $configured : [];

        $measurementId = isset($cfg['measurement_id']) && is_string($cfg['measurement_id'])
            ? strtoupper(trim($cfg['measurement_id']))
            : '';

        $gtmContainerId = isset($cfg['gtm_container_id']) && is_string($cfg['gtm_container_id'])
            ? strtoupper(trim($cfg['gtm_container_id']))
            : '';

        return [
            'enabled' => (bool) ($cfg['enabled'] ?? false),
            'measurement_id' => $measurementId !== '' ? $measurementId : null,
            'gtm_container_id' => $gtmContainerId !== '' ? $gtmContainerId : null,
            'anonymize_ip' => (bool) ($cfg['anonymize_ip'] ?? true),
            'require_cookie_consent' => (bool) ($cfg['require_cookie_consent'] ?? false),
            'exclude_staff_traffic' => (bool) ($cfg['exclude_staff_traffic'] ?? true),
            'track_spa_pageviews' => (bool) ($cfg['track_spa_pageviews'] ?? true),
            'track_ecommerce_events' => (bool) ($cfg['track_ecommerce_events'] ?? true),
            'track_user_role_dimension' => (bool) ($cfg['track_user_role_dimension'] ?? true),
            'debug_mode' => (bool) ($cfg['debug_mode'] ?? false),
        ];
    }

    /**
     * Hostinger & GitHub Actions automated SSH CI/CD deployment configuration.
     *
     * @return array{
     *     provider: string,
     *     github_repo: string,
     *     deploy_branch: string,
     *     ssh_host: string,
     *     ssh_port: int,
     *     ssh_username: string,
     *     ssh_target_dir: string,
     *     php_binary: string,
     *     composer_binary: string,
     *     auto_migrate: bool,
     *     auto_optimize: bool,
     *     auto_health_check: bool,
     *     webhook_secret: string,
     *     ssh_public_key: string|null
     * }
     */
    public static function deploymentSettings(): array
    {
        $configured = self::getValue('deployment_settings', []);
        $cfg = is_array($configured) ? $configured : [];

        $webhookSecret = isset($cfg['webhook_secret']) && is_string($cfg['webhook_secret']) && trim($cfg['webhook_secret']) !== ''
            ? trim($cfg['webhook_secret'])
            : 'mitlance_deploy_wh_'.substr(hash('sha256', (string) config('app.key', 'mitlance')), 0, 28);

        $sshPublicKey = isset($cfg['ssh_public_key']) && is_string($cfg['ssh_public_key']) && trim($cfg['ssh_public_key']) !== ''
            ? trim($cfg['ssh_public_key'])
            : null;

        return [
            'provider' => is_string($cfg['provider'] ?? null) && $cfg['provider'] !== '' ? $cfg['provider'] : 'hostinger',
            'github_repo' => is_string($cfg['github_repo'] ?? null) && trim($cfg['github_repo']) !== ''
                ? trim($cfg['github_repo'])
                : 'aftekharrahman-spec/Production_mitlance_marketplace',
            'deploy_branch' => is_string($cfg['deploy_branch'] ?? null) && trim($cfg['deploy_branch']) !== ''
                ? trim($cfg['deploy_branch'])
                : 'main',
            'ssh_host' => is_string($cfg['ssh_host'] ?? null) ? trim($cfg['ssh_host']) : '',
            'ssh_port' => max(1, min(65535, (int) ($cfg['ssh_port'] ?? 65002))),
            'ssh_username' => is_string($cfg['ssh_username'] ?? null) && trim($cfg['ssh_username']) !== ''
                ? trim($cfg['ssh_username'])
                : 'u388444897',
            'ssh_target_dir' => is_string($cfg['ssh_target_dir'] ?? null) && trim($cfg['ssh_target_dir']) !== ''
                ? trim($cfg['ssh_target_dir'])
                : '/home/u388444897/domains/mitlance.com/public_html',
            'php_binary' => is_string($cfg['php_binary'] ?? null) && trim($cfg['php_binary']) !== ''
                ? trim($cfg['php_binary'])
                : 'php',
            'composer_binary' => is_string($cfg['composer_binary'] ?? null) && trim($cfg['composer_binary']) !== ''
                ? trim($cfg['composer_binary'])
                : 'composer',
            'auto_migrate' => (bool) ($cfg['auto_migrate'] ?? true),
            'auto_optimize' => (bool) ($cfg['auto_optimize'] ?? true),
            'auto_health_check' => (bool) ($cfg['auto_health_check'] ?? true),
            'webhook_secret' => $webhookSecret,
            'ssh_public_key' => $sshPublicKey,
        ];
    }

    /**
     * Admin-manageable Registration Governance, Google OAuth 2.0 SSO, Anti-Abuse & Referral settings.
     *
     * @return array{
     *     google_oauth_enabled: bool,
     *     google_client_id: string|null,
     *     google_client_secret_encrypted: string|null,
     *     referral_program_enabled: bool,
     *     referral_referrer_bonus_connects: int,
     *     referral_referee_bonus_connects: int,
     *     require_terms_acceptance: bool,
     *     blocked_email_domains: string,
     *     default_country_code: string
     * }
     */
    public static function authSettings(): array
    {
        $configured = self::getValue('auth_settings', []);
        $cfg = is_array($configured) ? $configured : [];

        $clientId = isset($cfg['google_client_id']) && is_string($cfg['google_client_id']) && trim($cfg['google_client_id']) !== ''
            ? trim($cfg['google_client_id'])
            : null;

        $secretEnc = isset($cfg['google_client_secret_encrypted']) && is_string($cfg['google_client_secret_encrypted']) && trim($cfg['google_client_secret_encrypted']) !== ''
            ? trim($cfg['google_client_secret_encrypted'])
            : null;

        $defaultCountry = isset($cfg['default_country_code']) && is_string($cfg['default_country_code']) && preg_match('/^[A-Za-z]{2}$/', trim($cfg['default_country_code']))
            ? strtoupper(trim($cfg['default_country_code']))
            : 'US';

        $blockedDomains = isset($cfg['blocked_email_domains']) && is_string($cfg['blocked_email_domains'])
            ? trim($cfg['blocked_email_domains'])
            : 'mailinator.com,tempmail.com,10minutemail.com,guerrillamail.com,yopmail.com,trashmail.com';

        return [
            'google_oauth_enabled' => (bool) ($cfg['google_oauth_enabled'] ?? false),
            'google_client_id' => $clientId,
            'google_client_secret_encrypted' => $secretEnc,
            'referral_program_enabled' => (bool) ($cfg['referral_program_enabled'] ?? true),
            'referral_referrer_bonus_connects' => max(0, min(200, (int) ($cfg['referral_referrer_bonus_connects'] ?? 10))),
            'referral_referee_bonus_connects' => max(0, min(200, (int) ($cfg['referral_referee_bonus_connects'] ?? 15))),
            'require_terms_acceptance' => (bool) ($cfg['require_terms_acceptance'] ?? true),
            'blocked_email_domains' => $blockedDomains,
            'default_country_code' => $defaultCountry,
        ];
    }

    /**
     * Sanitized registration & Google OAuth settings safe for frontend Inertia props.
     *
     * @return array{
     *     google_oauth_enabled: bool,
     *     google_oauth_ready: bool,
     *     google_client_id: string|null,
     *     has_google_secret: bool,
     *     referral_program_enabled: bool,
     *     referral_referrer_bonus_connects: int,
     *     referral_referee_bonus_connects: int,
     *     require_terms_acceptance: bool,
     *     blocked_email_domains: string,
     *     default_country_code: string
     * }
     */
    public static function safeAuthSettings(): array
    {
        $raw = self::authSettings();
        $hasSecret = $raw['google_client_secret_encrypted'] !== null;
        $ready = $raw['google_oauth_enabled'] && $raw['google_client_id'] !== null && $hasSecret;
        unset($raw['google_client_secret_encrypted']);

        return [
            ...$raw,
            'has_google_secret' => $hasSecret,
            'google_oauth_ready' => $ready,
        ];
    }

    public static function decryptedGoogleClientSecret(): ?string
    {
        $encrypted = self::authSettings()['google_client_secret_encrypted'];

        return $encrypted !== null ? self::decryptSecret($encrypted) : null;
    }

    public static function isEmailDomainBlocked(string $email): bool
    {
        $parts = explode('@', strtolower(trim($email)));
        if (count($parts) !== 2) {
            return false;
        }
        $domain = trim($parts[1]);
        $rawList = self::authSettings()['blocked_email_domains'];
        if ($rawList === '') {
            return false;
        }

        $blocked = array_filter(array_map(
            fn (string $d): string => strtolower(trim($d)),
            preg_split('/[\s,;]+/', $rawList) ?: []
        ));

        return in_array($domain, $blocked, true);
    }

    /**
     * @return array{
     *     contests_enabled: bool,
     *     default_min_bidcoins: int,
     *     min_prize_cents: int,
     *     max_prize_cents: int,
     *     default_duration_days: int,
     *     max_duration_days: int,
     *     contest_commission_percent: float,
     *     refund_bidcoins_on_cancel: bool,
     *     refund_percent_on_withdraw: int,
     *     welcome_bidcoins_grant: int
     * }
     */
    public static function contestRules(): array
    {
        $configured = self::getValue('contest_rules', []);
        $merged = array_merge([
            'contests_enabled' => true,
            'default_min_bidcoins' => 5,
            'min_prize_cents' => 2500,
            'max_prize_cents' => 2500000,
            'default_duration_days' => 7,
            'max_duration_days' => 30,
            'contest_commission_percent' => 15.0,
            'refund_bidcoins_on_cancel' => true,
            'refund_percent_on_withdraw' => 50,
            'welcome_bidcoins_grant' => 25,
        ], is_array($configured) ? $configured : []);

        return [
            'contests_enabled' => (bool) $merged['contests_enabled'],
            'default_min_bidcoins' => max(1, (int) $merged['default_min_bidcoins']),
            'min_prize_cents' => max(500, (int) $merged['min_prize_cents']),
            'max_prize_cents' => max(10000, (int) $merged['max_prize_cents']),
            'default_duration_days' => max(1, min(30, (int) $merged['default_duration_days'])),
            'max_duration_days' => max(3, min(60, (int) $merged['max_duration_days'])),
            'contest_commission_percent' => max(0.0, min(40.0, (float) $merged['contest_commission_percent'])),
            'refund_bidcoins_on_cancel' => (bool) $merged['refund_bidcoins_on_cancel'],
            'refund_percent_on_withdraw' => max(0, min(100, (int) $merged['refund_percent_on_withdraw'])),
            'welcome_bidcoins_grant' => max(0, min(1000, (int) $merged['welcome_bidcoins_grant'])),
        ];
    }

    /**
     * @return list<array{key: string, label: string, bidcoins: int, bonus_bidcoins: int, price_cents: int, badge: string|null}>
     */
    public static function bidcoinPacks(): array
    {
        $configured = self::getValue('bidcoin_packs');

        $defaults = [
            [
                'key' => 'starter',
                'label' => 'Starter Bidcoin Pack',
                'bidcoins' => 50,
                'bonus_bidcoins' => 0,
                'price_cents' => 900,
                'badge' => null,
            ],
            [
                'key' => 'pro',
                'label' => 'Pro Competitor Pack',
                'bidcoins' => 150,
                'bonus_bidcoins' => 25,
                'price_cents' => 2400,
                'badge' => 'Most Popular',
            ],
            [
                'key' => 'agency',
                'label' => 'Agency Studio Pack',
                'bidcoins' => 400,
                'bonus_bidcoins' => 100,
                'price_cents' => 5500,
                'badge' => 'Best Value',
            ],
        ];

        if (! is_array($configured) || $configured === []) {
            return $defaults;
        }

        $packs = [];
        foreach ($configured as $item) {
            if (! is_array($item) || empty($item['key']) || empty($item['label'])) {
                continue;
            }
            $packs[] = [
                'key' => (string) $item['key'],
                'label' => (string) $item['label'],
                'bidcoins' => max(1, (int) ($item['bidcoins'] ?? 50)),
                'bonus_bidcoins' => max(0, (int) ($item['bonus_bidcoins'] ?? 0)),
                'price_cents' => max(100, (int) ($item['price_cents'] ?? 900)),
                'badge' => ! empty($item['badge']) ? (string) $item['badge'] : null,
            ];
        }

        return $packs !== [] ? $packs : $defaults;
    }

    /**
     * Super Admin encrypted Stripe payment gateway & Connect payout configuration.
     *
     * @return array{
     *     mode: string,
     *     publishable_key: string|null,
     *     secret_key_encrypted: string|null,
     *     webhook_secret_encrypted: string|null,
     *     statement_descriptor: string,
     *     connect_payouts_enabled: bool,
     *     connect_default_country: string,
     *     last_verified_at: string|null,
     *     last_verified_account_id: string|null
     * }
     */
    public static function stripeSettings(): array
    {
        $configured = self::getValue('stripe_settings', []);
        $cfg = is_array($configured) ? $configured : [];

        $rawMode = is_string($cfg['mode'] ?? null) ? trim($cfg['mode']) : '';
        $mode = in_array($rawMode, ['sandbox', 'stripe_test', 'stripe_live'], true) ? $rawMode : 'sandbox';

        $publishable = is_string($cfg['publishable_key'] ?? null) && trim($cfg['publishable_key']) !== ''
            ? trim($cfg['publishable_key'])
            : (is_string(config('services.stripe.key')) && trim((string) config('services.stripe.key')) !== ''
                ? trim((string) config('services.stripe.key'))
                : null);

        $secretEnc = is_string($cfg['secret_key_encrypted'] ?? null) && trim($cfg['secret_key_encrypted']) !== ''
            ? trim($cfg['secret_key_encrypted'])
            : null;

        $webhookEnc = is_string($cfg['webhook_secret_encrypted'] ?? null) && trim($cfg['webhook_secret_encrypted']) !== ''
            ? trim($cfg['webhook_secret_encrypted'])
            : null;

        $rawDescriptor = is_string($cfg['statement_descriptor'] ?? null) ? trim($cfg['statement_descriptor']) : '';
        $cleanDescriptor = strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', $rawDescriptor) ?? '');
        $descriptor = $cleanDescriptor !== '' ? substr($cleanDescriptor, 0, 22) : 'MITLANCE';

        $country = is_string($cfg['connect_default_country'] ?? null) && preg_match('/^[A-Za-z]{2}$/', trim($cfg['connect_default_country']))
            ? strtoupper(trim($cfg['connect_default_country']))
            : 'US';

        return [
            'mode' => $mode,
            'publishable_key' => $publishable,
            'secret_key_encrypted' => $secretEnc,
            'webhook_secret_encrypted' => $webhookEnc,
            'statement_descriptor' => $descriptor,
            'connect_payouts_enabled' => (bool) ($cfg['connect_payouts_enabled'] ?? false),
            'connect_default_country' => $country,
            'last_verified_at' => is_string($cfg['last_verified_at'] ?? null) && trim($cfg['last_verified_at']) !== ''
                ? trim($cfg['last_verified_at'])
                : null,
            'last_verified_account_id' => is_string($cfg['last_verified_account_id'] ?? null) && trim($cfg['last_verified_account_id']) !== ''
                ? trim($cfg['last_verified_account_id'])
                : null,
        ];
    }

    public static function decryptedStripeSecret(): ?string
    {
        $encrypted = self::stripeSettings()['secret_key_encrypted'];
        if ($encrypted !== null) {
            return self::decryptSecret($encrypted);
        }

        $envSecret = config('services.stripe.secret');

        return is_string($envSecret) && trim($envSecret) !== '' ? trim($envSecret) : null;
    }

    public static function decryptedStripeWebhookSecret(): ?string
    {
        $encrypted = self::stripeSettings()['webhook_secret_encrypted'];
        if ($encrypted !== null) {
            return self::decryptSecret($encrypted);
        }

        $envWebhook = config('services.stripe.webhook_secret');

        return is_string($envWebhook) && trim($envWebhook) !== '' ? trim($envWebhook) : null;
    }

    /**
     * Sanitized view of Stripe configuration safe for Inertia props (NEVER exposes plaintext or ciphertext secrets).
     *
     * @return array{
     *     mode: string,
     *     publishable_key: string|null,
     *     has_secret_key: bool,
     *     secret_key_masked: string|null,
     *     has_webhook_secret: bool,
     *     webhook_secret_masked: string|null,
     *     statement_descriptor: string,
     *     connect_payouts_enabled: bool,
     *     connect_default_country: string,
     *     last_verified_at: string|null,
     *     last_verified_account_id: string|null,
     *     is_stripe_active: bool,
     *     is_live_mode: bool,
     *     is_connect_ready: bool,
     *     using_env_secret_fallback: bool
     * }
     */
    public static function safeStripeSettings(): array
    {
        $raw = self::stripeSettings();
        $dbSecret = $raw['secret_key_encrypted'] !== null ? self::decryptSecret($raw['secret_key_encrypted']) : null;
        $envSecret = is_string(config('services.stripe.secret')) && trim((string) config('services.stripe.secret')) !== ''
            ? trim((string) config('services.stripe.secret'))
            : null;
        $effectiveSecret = $dbSecret ?? $envSecret;

        $dbWebhook = $raw['webhook_secret_encrypted'] !== null ? self::decryptSecret($raw['webhook_secret_encrypted']) : null;
        $envWebhook = is_string(config('services.stripe.webhook_secret')) && trim((string) config('services.stripe.webhook_secret')) !== ''
            ? trim((string) config('services.stripe.webhook_secret'))
            : null;
        $effectiveWebhook = $dbWebhook ?? $envWebhook;

        $envDriver = (string) config('services.stripe.driver', 'sandbox');
        $isStripeActive = ($raw['mode'] !== 'sandbox' && $effectiveSecret !== null)
            || ($raw['mode'] === 'sandbox' && $envDriver === 'stripe' && $effectiveSecret !== null);
        $isLiveMode = $isStripeActive && ($raw['mode'] === 'stripe_live' || str_starts_with((string) $effectiveSecret, 'sk_live_'));

        return [
            'mode' => $raw['mode'],
            'publishable_key' => $raw['publishable_key'],
            'has_secret_key' => $effectiveSecret !== null,
            'secret_key_masked' => self::maskSecretKey($effectiveSecret),
            'has_webhook_secret' => $effectiveWebhook !== null,
            'webhook_secret_masked' => self::maskSecretKey($effectiveWebhook),
            'statement_descriptor' => $raw['statement_descriptor'],
            'connect_payouts_enabled' => $raw['connect_payouts_enabled'],
            'connect_default_country' => $raw['connect_default_country'],
            'last_verified_at' => $raw['last_verified_at'],
            'last_verified_account_id' => $raw['last_verified_account_id'],
            'is_stripe_active' => $isStripeActive,
            'is_live_mode' => $isLiveMode,
            'is_connect_ready' => $isStripeActive && $raw['connect_payouts_enabled'],
            'using_env_secret_fallback' => $dbSecret === null && $envSecret !== null,
        ];
    }

    public static function maskSecretKey(?string $secret): ?string
    {
        if ($secret === null || $secret === '') {
            return null;
        }

        if (strlen($secret) <= 12) {
            return str_repeat('•', strlen($secret));
        }

        $prefix = substr($secret, 0, 8);
        $suffix = substr($secret, -4);

        return "{$prefix}••••••••{$suffix}";
    }

    /**
     * Super Admin encrypted OpenRouter AI Gig Architect & AI Thumbnail Engine configuration.
     *
     * @return array{
     *     enabled: bool,
     *     api_key_encrypted: string|null,
     *     base_url: string,
     *     primary_model: string,
     *     fallback_model: string,
     *     image_model: string,
     *     fallback_image_model: string,
     *     allow_builtin_fallback: bool,
     *     daily_limit_per_seller: int,
     *     daily_image_limit_per_seller: int,
     *     max_tokens: int,
     *     autonomous_sampling: bool,
     *     system_guardrails: string,
     *     last_verified_at: string|null,
     *     last_verified_label: string|null,
     *     last_image_verified_at: string|null,
     *     last_image_verified_model: string|null
     * }
     */
    public static function aiAgentSettings(): array
    {
        $configured = self::getValue('ai_agent_settings', []);
        $cfg = is_array($configured) ? $configured : [];

        $apiKeyEnc = is_string($cfg['api_key_encrypted'] ?? null) && trim($cfg['api_key_encrypted']) !== ''
            ? trim($cfg['api_key_encrypted'])
            : null;

        $baseUrl = is_string($cfg['base_url'] ?? null) && trim($cfg['base_url']) !== ''
            ? rtrim(trim($cfg['base_url']), '/')
            : 'https://openrouter.ai/api/v1';

        $primaryModel = is_string($cfg['primary_model'] ?? null) && trim($cfg['primary_model']) !== ''
            ? trim($cfg['primary_model'])
            : 'openai/gpt-4o-mini';

        $fallbackModel = is_string($cfg['fallback_model'] ?? null) && trim($cfg['fallback_model']) !== ''
            ? trim($cfg['fallback_model'])
            : 'google/gemini-2.0-flash-001';

        $imageModel = is_string($cfg['image_model'] ?? null) && trim($cfg['image_model']) !== ''
            ? trim($cfg['image_model'])
            : 'black-forest-labs/flux.2-klein-4b';

        $fallbackImageModel = array_key_exists('fallback_image_model', $cfg) && is_string($cfg['fallback_image_model'])
            ? trim($cfg['fallback_image_model'])
            : 'google/gemini-2.5-flash-image';

        $guardrails = is_string($cfg['system_guardrails'] ?? null) && trim($cfg['system_guardrails']) !== ''
            ? trim($cfg['system_guardrails'])
            : 'Write crisp, honest, international marketplace copy with zero off-platform contact details, realistic deliverables, and transparent tiered pricing.';

        return [
            'enabled' => (bool) ($cfg['enabled'] ?? true),
            'api_key_encrypted' => $apiKeyEnc,
            'base_url' => $baseUrl,
            'primary_model' => $primaryModel,
            'fallback_model' => $fallbackModel,
            'image_model' => $imageModel,
            'fallback_image_model' => $fallbackImageModel,
            'allow_builtin_fallback' => (bool) ($cfg['allow_builtin_fallback'] ?? true),
            'daily_limit_per_seller' => max(1, min(200, (int) ($cfg['daily_limit_per_seller'] ?? 15))),
            'daily_image_limit_per_seller' => max(1, min(200, (int) ($cfg['daily_image_limit_per_seller'] ?? 20))),
            'max_tokens' => max(800, min(8000, (int) ($cfg['max_tokens'] ?? 2600))),
            'autonomous_sampling' => true,
            'system_guardrails' => $guardrails,
            'last_verified_at' => is_string($cfg['last_verified_at'] ?? null) && trim($cfg['last_verified_at']) !== ''
                ? trim($cfg['last_verified_at'])
                : null,
            'last_verified_label' => is_string($cfg['last_verified_label'] ?? null) && trim($cfg['last_verified_label']) !== ''
                ? trim($cfg['last_verified_label'])
                : null,
            'last_image_verified_at' => is_string($cfg['last_image_verified_at'] ?? null) && trim($cfg['last_image_verified_at']) !== ''
                ? trim($cfg['last_image_verified_at'])
                : null,
            'last_image_verified_model' => is_string($cfg['last_image_verified_model'] ?? null) && trim($cfg['last_image_verified_model']) !== ''
                ? trim($cfg['last_image_verified_model'])
                : null,
        ];
    }

    public static function decryptedOpenRouterApiKey(): ?string
    {
        $encrypted = self::aiAgentSettings()['api_key_encrypted'];
        if ($encrypted !== null) {
            return self::decryptSecret($encrypted);
        }

        $envKey = config('services.openrouter.api_key');

        return is_string($envKey) && trim($envKey) !== '' ? trim($envKey) : null;
    }

    /**
     * Sanitized AI Agent configuration safe for Inertia props (never exposes raw API keys).
     *
     * @return array<string, mixed>
     */
    public static function safeAiAgentSettings(): array
    {
        $raw = self::aiAgentSettings();
        $dbKey = $raw['api_key_encrypted'] !== null ? self::decryptSecret($raw['api_key_encrypted']) : null;
        $envKey = is_string(config('services.openrouter.api_key')) && trim((string) config('services.openrouter.api_key')) !== ''
            ? trim((string) config('services.openrouter.api_key'))
            : null;
        $effectiveKey = $dbKey ?? $envKey;

        unset($raw['api_key_encrypted']);

        $isAiImageActive = $effectiveKey !== null && $raw['image_model'] !== 'built_in_studio';

        return [
            ...$raw,
            'has_api_key' => $effectiveKey !== null,
            'api_key_masked' => self::maskSecretKey($effectiveKey),
            'is_openrouter_configured' => $effectiveKey !== null,
            'is_ai_image_active' => $isAiImageActive,
            'is_ready' => $raw['enabled'] && ($effectiveKey !== null || $raw['allow_builtin_fallback']),
            'curated_text_models' => [
                ['id' => 'openai/gpt-4o-mini', 'label' => 'OpenAI GPT-4o Mini (Lowest Cost · Fast & High Value)'],
                ['id' => 'google/gemini-2.5-flash', 'label' => 'Google Gemini 2.5 Flash (Ultra-Fast Structured JSON)'],
                ['id' => 'google/gemini-2.0-flash-001', 'label' => 'Google Gemini 2.0 Flash (Low-Latency Fallback)'],
                ['id' => 'deepseek/deepseek-chat-v3-0324', 'label' => 'DeepSeek V3 (Cost-Efficient Reasoning)'],
                ['id' => 'openai/gpt-4o', 'label' => 'OpenAI GPT-4o (Flagship Copy & Strategy)'],
                ['id' => 'anthropic/claude-3.5-sonnet', 'label' => 'Anthropic Claude 3.5 Sonnet (Premium Copywriting)'],
                ['id' => 'google/gemini-2.5-pro', 'label' => 'Google Gemini 2.5 Pro (Deep Reasoning)'],
                ['id' => 'meta-llama/llama-3.3-70b-instruct', 'label' => 'Meta Llama 3.3 70B Instruct'],
            ],
            'curated_image_models' => [
                ['id' => 'black-forest-labs/flux.2-klein-4b', 'label' => 'FLUX.2 Klein 4B (~$0.014/img · Lowest Cost, Ultra-Fast · Recommended)'],
                ['id' => 'google/gemini-3.1-flash-lite-image', 'label' => 'Google Nano Banana 2 Lite / Gemini 3.1 Flash Lite Image (Ultra-Low Cost)'],
                ['id' => 'openai/gpt-image-2', 'label' => 'OpenAI GPT Image 2 (Low Cost Commercial Visuals)'],
                ['id' => 'openai/gpt-5-image-mini', 'label' => 'OpenAI GPT-5 Image Mini (Fast Multimodal Text+Visual)'],
                ['id' => 'google/gemini-2.5-flash-image', 'label' => 'Google Nano Banana / Gemini 2.5 Flash Image (~$0.039/img · Crisp Art)'],
                ['id' => 'black-forest-labs/flux-3-image-klein', 'label' => 'FLUX 3 Image Klein (Next-Gen Fast Commercial Art)'],
                ['id' => 'sourceful/riverflow-v2-fast', 'label' => 'Sourceful Riverflow V2 Fast (Low-Latency Creative Art)'],
                ['id' => 'google/gemini-3.1-flash-image', 'label' => 'Google Nano Banana 2 / Gemini 3.1 Flash Image (High-Detail)'],
                ['id' => 'built_in_studio', 'label' => 'Emergency Offline GD Template Only (Non-AI · Zero Cost)'],
            ],
        ];
    }

    private static function decryptSecret(string $encrypted): ?string
    {
        try {
            return Crypt::decryptString($encrypted);
        } catch (Throwable) {
            return null;
        }
    }
}
