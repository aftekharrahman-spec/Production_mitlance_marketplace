<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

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
     * @return array{site_name: string, support_email: string, footer_tagline: string, maintenance_mode: bool, allow_new_registrations: bool}
     */
    public static function siteSettings(): array
    {
        $configured = self::getValue('site_settings', []);

        return array_merge([
            'site_name' => 'Hirely Marketplace',
            'support_email' => 'support@hirely.test',
            'footer_tagline' => 'Escrow-protected global talent and freelance services.',
            'maintenance_mode' => false,
            'allow_new_registrations' => true,
        ], is_array($configured) ? $configured : []);
    }

    /**
     * @return array{default_meta_title: string, default_meta_description: string, robots_index: bool, og_site_name: string}
     */
    public static function seoSettings(): array
    {
        $configured = self::getValue('seo_settings', []);

        return array_merge([
            'default_meta_title' => 'Hirely — International Freelance Marketplace',
            'default_meta_description' => 'Hire vetted global freelancers across Gigs and milestone contracts backed by double-entry escrow.',
            'robots_index' => true,
            'og_site_name' => 'Hirely',
        ], is_array($configured) ? $configured : []);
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
}
