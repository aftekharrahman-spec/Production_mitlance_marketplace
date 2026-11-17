<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\MailDeliveryLog;
use App\Models\PlatformSetting;
use App\Models\PushCampaign;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Notifications\MarketplaceAlert;
use App\Services\Mail\DynamicMailConfigurator;
use App\Services\Notifications\WebPushService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Helper to generate a simulated client P-256 keypair and 16-byte auth secret.
 *
 * @return array{private_key: OpenSSLAsymmetricKey, public_b64: string, auth_b64: string}
 */
function makeSimulatedBrowserSubscriptionKeys(): array
{
    $opts = WebPushService::openSslOptions();
    $key = openssl_pkey_new($opts);
    expect($key)->not->toBeFalse();

    $details = openssl_pkey_get_details($key);
    expect($details)->toBeArray();

    $rawPub = "\x04"
        .str_pad((string) $details['ec']['x'], 32, "\x00", STR_PAD_LEFT)
        .str_pad((string) $details['ec']['y'], 32, "\x00", STR_PAD_LEFT);

    return [
        'private_key' => $key,
        'public_b64' => WebPushService::base64UrlEncode($rawPub),
        'auth_b64' => WebPushService::base64UrlEncode(random_bytes(16)),
    ];
}

it('enforces RBAC on /admin/communications and protects encrypted secrets from Inertia responses', function () {
    $buyer = User::factory()->buyer()->create();
    $seller = User::factory()->seller()->create();
    $support = User::factory()->staff(Role::Support)->create();
    $admin = User::factory()->staff(Role::Admin)->create();
    $superAdmin = User::factory()->staff(Role::SuperAdmin)->create();

    foreach ([$buyer, $seller, $support] as $unauthorized) {
        $this->actingAs($unauthorized)->get(route('admin.communications.index'))->assertForbidden();
        $this->actingAs($unauthorized)->put(route('admin.communications.smtp.update'), [])->assertForbidden();
        $this->actingAs($unauthorized)->put(route('admin.communications.push.update'), [])->assertForbidden();
        $this->actingAs($unauthorized)->post(route('admin.communications.campaigns.store'), [])->assertForbidden();
    }

    PlatformSetting::setValue('smtp_settings', [
        'enabled' => true,
        'driver' => 'log',
        'host' => 'smtp.example.test',
        'port' => 587,
        'encryption' => 'tls',
        'username' => 'mailer-user',
        'password_encrypted' => Crypt::encryptString('super-secret-smtp-token'),
        'from_address' => 'noreply@hirely.test',
        'from_name' => 'Hirely',
    ]);

    $pair = app(WebPushService::class)->generateVapidKeyPair();
    PlatformSetting::setValue('push_settings', [
        'enabled' => true,
        'subject' => 'mailto:ops@hirely.test',
        'vapid_public_key' => $pair['public_key'],
        'vapid_private_key_encrypted' => Crypt::encryptString($pair['private_key_pem']),
    ]);

    foreach ([$admin, $superAdmin] as $authorized) {
        $this->actingAs($authorized)
            ->get(route('admin.communications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/communications/index')
                ->where('smtpSettings.has_password', true)
                ->missing('smtpSettings.password_encrypted')
                ->missing('smtpSettings.password')
                ->where('pushSettings.has_vapid_keys', true)
                ->where('pushSettings.vapid_public_key', $pair['public_key'])
                ->missing('pushSettings.vapid_private_key_encrypted')
            );
    }
});

it('persists encrypted SMTP settings, sends test emails with delivery telemetry, and enforces global email controls', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $member = User::factory()->buyer()->create();

    $this->actingAs($admin)
        ->put(route('admin.communications.smtp.update'), [
            'enabled' => true,
            'driver' => 'log',
            'host' => 'smtp.postmarkapp.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'pm-server-token',
            'password' => 'top-secret-password-99',
            'from_address' => 'ops@hirely.test',
            'from_name' => 'Hirely Ops',
            'reply_to_address' => 'support@hirely.test',
            'reply_to_name' => 'Support Team',
            'timeout_seconds' => 20,
            'verify_peer' => true,
            'global_email_enabled' => true,
            'email_categories' => [
                'messages' => false,
                'orders' => true,
                'offers' => true,
                'announcements' => true,
            ],
        ])
        ->assertRedirect();

    $stored = PlatformSetting::smtpSettings();
    expect($stored['enabled'])->toBeTrue()
        ->and($stored['password_encrypted'])->not->toBeNull()
        ->and($stored['password_encrypted'])->not->toBe('top-secret-password-99')
        ->and(PlatformSetting::decryptedSmtpPassword())->toBe('top-secret-password-99');

    // Updating without typing a new password preserves existing encrypted password
    $this->actingAs($admin)
        ->put(route('admin.communications.smtp.update'), [
            'enabled' => true,
            'driver' => 'log',
            'host' => 'smtp.postmarkapp.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'pm-server-token',
            'password' => '',
            'clear_password' => false,
            'from_address' => 'ops@hirely.test',
            'from_name' => 'Hirely Ops',
            'timeout_seconds' => 20,
            'verify_peer' => true,
            'global_email_enabled' => true,
            'email_categories' => [
                'messages' => false,
                'orders' => true,
                'offers' => true,
                'announcements' => true,
            ],
        ])
        ->assertRedirect();

    expect(PlatformSetting::decryptedSmtpPassword())->toBe('top-secret-password-99');

    // Run diagnostic SMTP test (against 'log' driver so no external socket needed)
    $this->actingAs($admin)
        ->postJson(route('admin.communications.smtp.test'), [
            'recipient_email' => 'probe@hirely.test',
            'driver' => 'log',
            'host' => 'smtp.postmarkapp.com',
            'port' => 587,
            'encryption' => 'tls',
            'from_address' => 'ops@hirely.test',
            'from_name' => 'Hirely Ops',
        ])
        ->assertOk()
        ->assertJson([
            'success' => true,
            'mailer' => 'log',
        ]);

    $log = MailDeliveryLog::query()->firstOrFail();
    expect($log->recipient_email)->toBe('probe@hirely.test')
        ->and($log->category)->toBe('smtp_test')
        ->and($log->status)->toBe('sent')
        ->and($log->latency_ms)->not->toBeNull();

    // Global category override suppresses 'messages' email even if member kept email_messages=true
    Mail::fake();
    $configurator = app(DynamicMailConfigurator::class);
    expect($configurator->isEmailCategoryAllowed('messages'))->toBeFalse()
        ->and($configurator->isEmailCategoryAllowed('orders'))->toBeTrue();

    $msgAlert = new MarketplaceAlert('messages', 'DM', 'Hello', '/inbox');
    $orderAlert = new MarketplaceAlert('orders', 'Order', 'Funded', '/orders');
    expect($msgAlert->via($member))->toBe(['database'])
        ->and($orderAlert->via($member))->toBe(['database', 'mail']);

    // Clear logs works and records audit entry
    $this->actingAs($admin)->delete(route('admin.communications.mail-logs.clear'))->assertRedirect();
    expect(MailDeliveryLog::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'communications.mail_logs_cleared')->exists())->toBeTrue();
});

it('generates valid VAPID P-256 keys, signs ES256 JWTs, and encrypts RFC 8291 aes128gcm payloads verifiable by client keys', function () {
    $webPush = app(WebPushService::class);
    $vapid = $webPush->generateVapidKeyPair();

    $rawVapidPub = WebPushService::base64UrlDecode($vapid['public_key']);
    expect(strlen($rawVapidPub))->toBe(65)
        ->and($rawVapidPub[0])->toBe("\x04");

    $jwt = $webPush->signVapidJwt('https://fcm.googleapis.com/fcm/send/token-123', 'mailto:ops@hirely.test', $vapid['private_key_pem']);
    $parts = explode('.', $jwt);
    expect(count($parts))->toBe(3);

    $claims = json_decode(WebPushService::base64UrlDecode($parts[1]), true);
    expect($claims['aud'])->toBe('https://fcm.googleapis.com')
        ->and($claims['sub'])->toBe('mailto:ops@hirely.test');

    // Encrypt on server -> Decrypt cleanly on simulated client browser using client P-256 private key
    $browser = makeSimulatedBrowserSubscriptionKeys();
    $plaintext = json_encode(['title' => 'Escrow Funded', 'body' => 'Order #HRL-9001 funded cleanly', 'url' => '/orders/1'], JSON_THROW_ON_ERROR);
    $body = $webPush->encryptPayload($plaintext, $browser['public_b64'], $browser['auth_b64']);

    // Parse RFC 8188 aes128gcm header: salt(16) + rs(4) + idlen(1) + asPublic(65) + ciphertext + tag(16)
    $salt = substr($body, 0, 16);
    $idLen = ord($body[20]);
    expect($idLen)->toBe(65);
    $asPublic = substr($body, 21, 65);
    $encryptedAndTag = substr($body, 86);
    $tag = substr($encryptedAndTag, -16);
    $ciphertext = substr($encryptedAndTag, 0, -16);

    $asPubKey = openssl_pkey_get_public(WebPushService::rawP256PublicKeyToPem($asPublic));
    expect($asPubKey)->not->toBeFalse();

    $shared = openssl_pkey_derive($asPubKey, $browser['private_key'], 32);
    $uaPublic = WebPushService::base64UrlDecode($browser['public_b64']);
    $authSecret = WebPushService::base64UrlDecode($browser['auth_b64']);

    $ikm = hash_hkdf('sha256', (string) $shared, 32, "WebPush: info\x00".$uaPublic.$asPublic, $authSecret);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

    $decryptedPadded = openssl_decrypt($ciphertext, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    expect($decryptedPadded)->not->toBeFalse()
        ->and(rtrim((string) $decryptedPadded, "\x00\x02"))->toBe($plaintext);
});

it('manages browser push subscriptions, integrates WebPushChannel cleanly, auto-expires 410 endpoints, and supports VAPID rotation', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $seller = User::factory()->seller()->create();
    $otherBuyer = User::factory()->buyer()->create();

    // Enabling push automatically generates VAPID P-256 keys if missing
    $this->actingAs($admin)
        ->put(route('admin.communications.push.update'), [
            'enabled' => true,
            'subject' => 'mailto:alerts@hirely.test',
            'default_ttl_seconds' => 3600,
            'default_urgency' => 'high',
            'default_icon_url' => '/logo.svg',
            'default_badge_url' => '/logo.svg',
            'push_categories' => [
                'messages' => true,
                'orders' => true,
                'offers' => true,
                'announcements' => true,
            ],
        ])
        ->assertRedirect();

    expect(PlatformSetting::safePushSettings()['has_vapid_keys'])->toBeTrue();

    $browserKeys = makeSimulatedBrowserSubscriptionKeys();

    // Seller subscribes browser device
    $this->actingAs($seller)
        ->postJson(route('push-subscriptions.store'), [
            'endpoint' => 'https://updates.push.services.mozilla.com/wpush/v2/sub-seller-1',
            'public_key' => $browserKeys['public_b64'],
            'auth_token' => $browserKeys['auth_b64'],
            'content_encoding' => 'aes128gcm',
            'device_label' => 'Work Laptop Chrome',
        ])
        ->assertCreated();

    $sub = PushSubscription::query()->firstOrFail();

    // Another user cannot revoke Seller's device
    $this->actingAs($otherBuyer)
        ->deleteJson(route('push-subscriptions.destroy', $sub->id))
        ->assertForbidden();

    // MarketplaceAlert now includes WebPushChannel automatically
    $alert = new MarketplaceAlert('orders', 'New Order', 'Buyer placed an order.', '/seller/orders');
    expect($alert->via($seller))->toContain(WebPushChannel::class);

    // Self-test succeeds against push gateway -> updates last_pushed_at, then 410 Gone auto-deactivates expired endpoint cleanly
    Http::fake([
        'updates.push.services.mozilla.com/*' => Http::sequence()
            ->push('', 201)
            ->push('Subscription expired', 410),
    ]);

    $this->actingAs($seller)
        ->postJson(route('push-subscriptions.test'))
        ->assertOk()
        ->assertJson(['sent' => 1, 'failed' => 0]);

    expect($sub->fresh()->last_pushed_at)->not->toBeNull()
        ->and($sub->fresh()->is_active)->toBeTrue();

    $this->actingAs($admin)
        ->post(route('admin.communications.push.devices.test', $sub->id))
        ->assertRedirect();

    expect($sub->fresh()->is_active)->toBeFalse()
        ->and($sub->fresh()->last_error)->toContain('HTTP 410');

    // Admin rotating VAPID keys generates new keypair cleanly
    $oldPublic = PlatformSetting::pushSettings()['vapid_public_key'];
    $this->actingAs($admin)
        ->post(route('admin.communications.push.vapid'), ['deactivate_existing' => true])
        ->assertRedirect();

    expect(PlatformSetting::pushSettings()['vapid_public_key'])->not->toBe($oldPublic);
});

it('creates, dispatches, targets, schedules, and cancels multi-channel Admin Push Campaigns', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $seller = User::factory()->seller()->create();
    $buyer = User::factory()->buyer()->create();

    // Enable Push + Mail log mode
    $this->actingAs($admin)
        ->put(route('admin.communications.push.update'), [
            'enabled' => true,
            'subject' => 'mailto:ops@hirely.test',
            'default_ttl_seconds' => 3600,
            'default_urgency' => 'normal',
            'default_icon_url' => '/logo.svg',
            'default_badge_url' => '/logo.svg',
            'push_categories' => [
                'messages' => true,
                'orders' => true,
                'offers' => true,
                'announcements' => true,
            ],
        ])
        ->assertRedirect();

    $keys1 = makeSimulatedBrowserSubscriptionKeys();
    $keys2 = makeSimulatedBrowserSubscriptionKeys();

    $this->actingAs($seller)->postJson(route('push-subscriptions.store'), [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/seller-dev-1',
        'public_key' => $keys1['public_b64'],
        'auth_token' => $keys1['auth_b64'],
    ])->assertCreated();

    $this->actingAs($buyer)->postJson(route('push-subscriptions.store'), [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/buyer-dev-1',
        'public_key' => $keys2['public_b64'],
        'auth_token' => $keys2['auth_b64'],
    ])->assertCreated();

    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
    Mail::fake();

    // Immediate campaign targeting all_subscribed across Push + In-App + Email
    $this->actingAs($admin)
        ->post(route('admin.communications.campaigns.store'), [
            'title' => 'Weekend Boost Active',
            'body' => 'Enjoy faster escrow clearance across eligible projects.',
            'action_url' => '/gigs',
            'audience_type' => 'all_subscribed',
            'channels' => ['push' => true, 'in_app' => true, 'email' => true],
            'urgency' => 'high',
            'dispatch_mode' => 'now',
        ])
        ->assertRedirect();

    $campaign = PushCampaign::query()->firstOrFail();
    expect($campaign->status)->toBe('sent')
        ->and($campaign->target_count)->toBe(2)
        ->and($campaign->delivered_count)->toBe(2)
        ->and($campaign->in_app_count)->toBe(2)
        ->and($campaign->email_count)->toBe(2)
        ->and($seller->notifications()->count())->toBe(1)
        ->and($buyer->notifications()->count())->toBe(1);

    // Specific user IDs campaign reaches ONLY Buyer
    $this->actingAs($admin)
        ->post(route('admin.communications.campaigns.store'), [
            'title' => 'VIP Buyer Credit',
            'body' => 'Claim your workspace credit.',
            'action_url' => '/billing',
            'audience_type' => 'specific_users',
            'specific_user_ids' => (string) $buyer->id,
            'channels' => ['push' => true, 'in_app' => true, 'email' => false],
            'urgency' => 'normal',
            'dispatch_mode' => 'now',
        ])
        ->assertRedirect();

    $specificCampaign = PushCampaign::query()->latest('id')->firstOrFail();
    expect($specificCampaign->target_count)->toBe(1)
        ->and($specificCampaign->delivered_count)->toBe(1)
        ->and($buyer->notifications()->count())->toBe(2)
        ->and($seller->notifications()->count())->toBe(1);

    // Scheduled campaign due execution via Artisan command
    $this->actingAs($admin)
        ->post(route('admin.communications.campaigns.store'), [
            'title' => 'Scheduled Maintenance Notice',
            'body' => 'Brief maintenance window tonight.',
            'action_url' => '/help',
            'audience_type' => 'sellers',
            'channels' => ['push' => false, 'in_app' => true, 'email' => false],
            'urgency' => 'low',
            'dispatch_mode' => 'schedule',
            'scheduled_at' => now()->addHour()->toIso8601String(),
        ])
        ->assertRedirect();

    $scheduled = PushCampaign::query()->latest('id')->firstOrFail();
    expect($scheduled->status)->toBe('scheduled');

    $scheduled->forceFill(['scheduled_at' => now()->subMinute()])->save();
    $this->artisan('app:dispatch-scheduled-campaigns')->assertSuccessful();

    expect($scheduled->fresh()->status)->toBe('sent')
        ->and($scheduled->fresh()->in_app_count)->toBe(1);

    // Draft campaign cancel check
    $this->actingAs($admin)
        ->post(route('admin.communications.campaigns.store'), [
            'title' => 'Cancelled Draft',
            'body' => 'Will not go out.',
            'action_url' => '/dashboard',
            'audience_type' => 'staff',
            'channels' => ['push' => false, 'in_app' => true, 'email' => false],
            'urgency' => 'normal',
            'dispatch_mode' => 'draft',
        ])
        ->assertRedirect();

    $draft = PushCampaign::query()->latest('id')->firstOrFail();
    $this->actingAs($admin)->post(route('admin.communications.campaigns.cancel', $draft->id))->assertRedirect();
    expect($draft->fresh()->status)->toBe('cancelled');
});
