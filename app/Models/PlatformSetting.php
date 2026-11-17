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
}
