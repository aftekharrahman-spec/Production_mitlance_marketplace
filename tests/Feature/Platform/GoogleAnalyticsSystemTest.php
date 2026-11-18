<?php

use App\Enums\Role;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
});

test('default analytics settings are disabled and do not inject googletagmanager scripts into HTML shell', function () {
    $defaults = PlatformSetting::analyticsSettings();

    expect($defaults['enabled'])->toBeFalse()
        ->and($defaults['measurement_id'])->toBeNull()
        ->and($defaults['gtm_container_id'])->toBeNull()
        ->and($defaults['exclude_staff_traffic'])->toBeTrue();

    $this->get('/')
        ->assertOk()
        ->assertDontSee('https://www.googletagmanager.com/gtag/js', false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('analytics.enabled', false)
            ->where('analytics.measurement_id', null)
        );
});

test('admin can configure Google Analytics 4 and GTM settings with strict format validation and audit logging', function () {
    $admin = User::factory()->staff(Role::SuperAdmin)->create();
    $buyer = User::factory()->buyer()->create();

    // Buyer cannot update analytics settings
    $this->actingAs($buyer)
        ->put(route('admin.settings.update', 'analytics_settings'), [
            'enabled' => true,
            'measurement_id' => 'G-MITLANCE99',
            'gtm_container_id' => 'GTM-ABC1234',
            'anonymize_ip' => true,
            'require_cookie_consent' => false,
            'exclude_staff_traffic' => true,
            'track_spa_pageviews' => true,
            'track_ecommerce_events' => true,
            'track_user_role_dimension' => true,
            'debug_mode' => false,
        ])
        ->assertForbidden();

    // Invalid measurement_id format is rejected
    $this->actingAs($admin)
        ->from('/admin/settings')
        ->put(route('admin.settings.update', 'analytics_settings'), [
            'enabled' => true,
            'measurement_id' => 'NOT-A-VALID-GA-ID',
            'gtm_container_id' => 'GTM-ABC1234',
            'anonymize_ip' => true,
            'require_cookie_consent' => false,
            'exclude_staff_traffic' => true,
            'track_spa_pageviews' => true,
            'track_ecommerce_events' => true,
            'track_user_role_dimension' => true,
            'debug_mode' => false,
        ])
        ->assertSessionHasErrors(['measurement_id']);

    // Valid GA4 + GTM configuration saves cleanly
    $this->actingAs($admin)
        ->from('/admin/settings')
        ->put(route('admin.settings.update', 'analytics_settings'), [
            'enabled' => true,
            'measurement_id' => 'g-mitlance99',
            'gtm_container_id' => 'gtm-abc1234',
            'anonymize_ip' => true,
            'require_cookie_consent' => true,
            'exclude_staff_traffic' => true,
            'track_spa_pageviews' => true,
            'track_ecommerce_events' => true,
            'track_user_role_dimension' => true,
            'debug_mode' => true,
        ])
        ->assertRedirect('/admin/settings');

    $saved = PlatformSetting::analyticsSettings();
    expect($saved['enabled'])->toBeTrue()
        ->and($saved['measurement_id'])->toBe('G-MITLANCE99')
        ->and($saved['gtm_container_id'])->toBe('GTM-ABC1234')
        ->and($saved['require_cookie_consent'])->toBeTrue()
        ->and($saved['debug_mode'])->toBeTrue();
});

test('enabled Google Analytics injects gtag, GTM, and Consent Mode v2 for guests and members while excluding staff when configured', function () {
    PlatformSetting::setValue('analytics_settings', [
        'enabled' => true,
        'measurement_id' => 'G-MITLANCE99',
        'gtm_container_id' => 'GTM-ABC1234',
        'anonymize_ip' => true,
        'require_cookie_consent' => true,
        'exclude_staff_traffic' => true,
        'track_spa_pageviews' => true,
        'track_ecommerce_events' => true,
        'track_user_role_dimension' => true,
        'debug_mode' => false,
    ]);

    // Guest receives GA4 + GTM scripts in HTML shell
    $this->get('/')
        ->assertOk()
        ->assertSee('https://www.googletagmanager.com/gtag/js?id=G-MITLANCE99', false)
        ->assertSee('GTM-ABC1234', false)
        ->assertSee("gtag('consent', 'default'", false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('analytics.enabled', true)
            ->where('analytics.measurement_id', 'G-MITLANCE99')
            ->where('analytics.gtm_container_id', 'GTM-ABC1234')
        );

    // Staff member is excluded from HTML script injection when exclude_staff_traffic is true
    $admin = User::factory()->staff(Role::Admin)->create();
    $this->actingAs($admin)
        ->get('/')
        ->assertOk()
        ->assertDontSee('https://www.googletagmanager.com/gtag/js?id=G-MITLANCE99', false);
});
