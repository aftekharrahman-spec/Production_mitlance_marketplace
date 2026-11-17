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

        return array_merge([
            'buyer_fee_percent' => 5.0,
            'buyer_small_order_fee_cents' => 200,
            'buyer_small_order_threshold_cents' => 10000,
            'seller_commission_percent' => 20.0,
            'clearance_days' => 14,
            'auto_complete_days' => 3,
        ], is_array($configured) ? $configured : []);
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
}
