<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\DispatchPushCampaignAction;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\MailDeliveryLog;
use App\Models\PlatformSetting;
use App\Models\PushCampaign;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Mail\DynamicMailConfigurator;
use App\Services\Notifications\WebPushService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CommunicationsController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        $mailStatus = (string) $request->query('mail_status', 'all');

        $mailLogsQuery = MailDeliveryLog::query()->latest('id');
        if (in_array($mailStatus, ['sent', 'failed'], true)) {
            $mailLogsQuery->where('status', $mailStatus);
        }

        $mailLogs = $mailLogsQuery
            ->limit(40)
            ->get()
            ->map(fn (MailDeliveryLog $log) => [
                'id' => $log->id,
                'mailer' => $log->mailer,
                'recipient_email' => $log->recipient_email,
                'subject' => $log->subject,
                'category' => $log->category,
                'status' => $log->status,
                'latency_ms' => $log->latency_ms,
                'error_message' => $log->error_message,
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->values();

        $subscriptions = PushSubscription::query()
            ->with('user:id,name,username,email,is_staff')
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (PushSubscription $sub) => [
                'id' => $sub->id,
                'user_id' => $sub->user_id,
                'user_name' => $sub->user->name,
                'user_email' => $sub->user->email,
                'user_username' => $sub->user->username,
                'device_label' => $sub->device_label ?? 'Web Device',
                'browser_name' => $sub->browser_name ?? 'Web',
                'is_active' => $sub->is_active,
                'failure_count' => $sub->failure_count,
                'last_error' => $sub->last_error,
                'last_pushed_at' => $sub->last_pushed_at?->toIso8601String(),
                'created_at' => $sub->created_at?->toIso8601String(),
            ])
            ->values();

        $campaigns = PushCampaign::query()
            ->with('creator:id,name')
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (PushCampaign $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'body' => $c->body,
                'action_url' => $c->action_url,
                'audience_type' => $c->audience_type,
                'channels' => $c->channels,
                'urgency' => $c->urgency,
                'status' => $c->status,
                'creator_name' => $c->created_by !== null ? $c->creator->name : 'System',
                'scheduled_at' => $c->scheduled_at?->toIso8601String(),
                'sent_at' => $c->sent_at?->toIso8601String(),
                'target_count' => $c->target_count,
                'delivered_count' => $c->delivered_count,
                'failed_count' => $c->failed_count,
                'in_app_count' => $c->in_app_count,
                'email_count' => $c->email_count,
                'created_at' => $c->created_at?->toIso8601String(),
            ])
            ->values();

        $since24h = CarbonImmutable::now()->subDay();
        $emailsSent24h = MailDeliveryLog::query()->where('created_at', '>=', $since24h)->where('status', 'sent')->count();
        $emailsFailed24h = MailDeliveryLog::query()->where('created_at', '>=', $since24h)->where('status', 'failed')->count();

        $activeSubsCount = PushSubscription::query()->active()->count();
        $subscribedUsersCount = (int) PushSubscription::query()->active()->distinct('user_id')->count('user_id');

        $audienceCounts = [
            'all_subscribed' => $subscribedUsersCount,
            'buyers' => User::query()
                ->where('status', UserStatus::Active->value)
                ->where('is_staff', false)
                ->whereDoesntHave('roles', fn ($q) => $q->where('name', Role::Seller->value))
                ->count(),
            'sellers' => User::query()
                ->where('status', UserStatus::Active->value)
                ->where('is_staff', false)
                ->whereHas('roles', fn ($q) => $q->where('name', Role::Seller->value))
                ->count(),
            'staff' => User::query()
                ->where('status', UserStatus::Active->value)
                ->where('is_staff', true)
                ->count(),
        ];

        return Inertia::render('admin/communications/index', [
            'overview' => [
                'active_subscriptions' => $activeSubsCount,
                'subscribed_users' => $subscribedUsersCount,
                'campaigns_sent' => PushCampaign::query()->whereIn('status', ['sent', 'partial'])->count(),
                'scheduled_campaigns' => PushCampaign::query()->where('status', 'scheduled')->count(),
                'emails_sent_24h' => $emailsSent24h,
                'emails_failed_24h' => $emailsFailed24h,
            ],
            'smtpSettings' => PlatformSetting::safeSmtpSettings(),
            'pushSettings' => PlatformSetting::safePushSettings(),
            'mailLogs' => $mailLogs,
            'mailFilter' => $mailStatus,
            'subscriptions' => $subscriptions,
            'campaigns' => $campaigns,
            'audienceCounts' => $audienceCounts,
        ]);
    }

    public function updateSmtp(
        Request $request,
        DynamicMailConfigurator $configurator,
        AuditLogger $audit,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'driver' => ['required', Rule::in(['smtp', 'failover', 'log', 'sendmail'])],
            'host' => ['required', 'string', 'max:190'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:255'],
            'clear_password' => ['sometimes', 'boolean'],
            'from_address' => ['required', 'email', 'max:160'],
            'from_name' => ['required', 'string', 'min:2', 'max:100'],
            'reply_to_address' => ['nullable', 'email', 'max:160'],
            'reply_to_name' => ['nullable', 'string', 'max:100'],
            'timeout_seconds' => ['required', 'integer', 'min:5', 'max:60'],
            'verify_peer' => ['required', 'boolean'],
            'global_email_enabled' => ['required', 'boolean'],
            'email_categories' => ['required', 'array'],
            'email_categories.messages' => ['required', 'boolean'],
            'email_categories.orders' => ['required', 'boolean'],
            'email_categories.offers' => ['required', 'boolean'],
            'email_categories.announcements' => ['required', 'boolean'],
        ]);

        $existing = PlatformSetting::smtpSettings();
        $passwordEncrypted = $existing['password_encrypted'];

        if (! empty($data['clear_password'])) {
            $passwordEncrypted = null;
        } elseif (! empty($data['password'])) {
            $passwordEncrypted = Crypt::encryptString((string) $data['password']);
        }

        $payload = [
            'enabled' => (bool) $data['enabled'],
            'driver' => (string) $data['driver'],
            'host' => trim((string) $data['host']),
            'port' => (int) $data['port'],
            'encryption' => (string) $data['encryption'],
            'username' => trim((string) ($data['username'] ?? '')),
            'password_encrypted' => $passwordEncrypted,
            'from_address' => trim((string) $data['from_address']),
            'from_name' => trim((string) $data['from_name']),
            'reply_to_address' => ! empty($data['reply_to_address']) ? trim((string) $data['reply_to_address']) : null,
            'reply_to_name' => ! empty($data['reply_to_name']) ? trim((string) $data['reply_to_name']) : null,
            'timeout_seconds' => (int) $data['timeout_seconds'],
            'verify_peer' => (bool) $data['verify_peer'],
            'global_email_enabled' => (bool) $data['global_email_enabled'],
            'email_categories' => [
                'messages' => (bool) $data['email_categories']['messages'],
                'orders' => (bool) $data['email_categories']['orders'],
                'offers' => (bool) $data['email_categories']['offers'],
                'announcements' => (bool) $data['email_categories']['announcements'],
            ],
        ];

        PlatformSetting::setValue('smtp_settings', $payload);
        $configurator->apply(force: true);

        $audit->log(
            action: 'communications.smtp_updated',
            summary: "Updated SMTP transport settings ({$payload['driver']} @ {$payload['host']}:{$payload['port']})",
            actor: $actor,
            metadata: [
                'enabled' => $payload['enabled'],
                'driver' => $payload['driver'],
                'host' => $payload['host'],
                'port' => $payload['port'],
                'encryption' => $payload['encryption'],
                'global_email_enabled' => $payload['global_email_enabled'],
            ],
        );

        return back()->with('success', __('SMTP configuration saved and applied cleanly.'));
    }

    public function testSmtp(
        Request $request,
        DynamicMailConfigurator $configurator,
        AuditLogger $audit,
    ): JsonResponse|RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        $data = $request->validate([
            'recipient_email' => ['required', 'email', 'max:160'],
            'driver' => ['sometimes', Rule::in(['smtp', 'failover', 'log', 'sendmail'])],
            'host' => ['sometimes', 'string', 'max:190'],
            'port' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'encryption' => ['sometimes', Rule::in(['tls', 'ssl', 'none'])],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:255'],
            'from_address' => ['sometimes', 'email', 'max:160'],
            'from_name' => ['sometimes', 'string', 'max:100'],
            'timeout_seconds' => ['sometimes', 'integer', 'min:5', 'max:60'],
            'verify_peer' => ['sometimes', 'boolean'],
        ]);

        $override = null;
        if (isset($data['driver']) || isset($data['host'])) {
            $override = [
                'enabled' => true,
                ...array_filter([
                    'driver' => $data['driver'] ?? null,
                    'host' => $data['host'] ?? null,
                    'port' => isset($data['port']) ? (int) $data['port'] : null,
                    'encryption' => $data['encryption'] ?? null,
                    'username' => $data['username'] ?? null,
                    'from_address' => $data['from_address'] ?? null,
                    'from_name' => $data['from_name'] ?? null,
                    'timeout_seconds' => isset($data['timeout_seconds']) ? (int) $data['timeout_seconds'] : null,
                ], fn ($v) => $v !== null),
                'verify_peer' => $data['verify_peer'] ?? PlatformSetting::smtpSettings()['verify_peer'],
            ];

            if (! empty($data['password'])) {
                $override['password_plain'] = (string) $data['password'];
            }
        }

        $result = $configurator->testDelivery(
            recipient: (string) $data['recipient_email'],
            triggeredBy: $actor->email,
            overrideConfig: $override,
        );

        $audit->log(
            action: 'communications.smtp_tested',
            summary: $result['success']
                ? "SMTP test email sent to {$data['recipient_email']} ({$result['latency_ms']}ms)"
                : "SMTP test email failed for {$data['recipient_email']}",
            actor: $actor,
            metadata: $result,
        );

        if ($request->wantsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        return $result['success']
            ? back()->with('success', "Test email sent to {$data['recipient_email']} in {$result['latency_ms']}ms.")
            : back()->with('error', "SMTP test failed: {$result['error']}");
    }

    public function clearMailLogs(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        $deleted = MailDeliveryLog::query()->delete();

        $audit->log(
            action: 'communications.mail_logs_cleared',
            summary: "Cleared {$deleted} SMTP delivery log entries",
            actor: $actor,
        );

        return back()->with('success', __("Cleared {$deleted} mail delivery log records."));
    }

    public function updatePushSettings(
        Request $request,
        WebPushService $webPush,
        AuditLogger $audit,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'subject' => ['required', 'string', 'max:190'],
            'default_ttl_seconds' => ['required', 'integer', 'min:60', 'max:2419200'],
            'default_urgency' => ['required', Rule::in(['very-low', 'low', 'normal', 'high'])],
            'default_icon_url' => ['required', 'string', 'max:255'],
            'default_badge_url' => ['required', 'string', 'max:255'],
            'push_categories' => ['required', 'array'],
            'push_categories.messages' => ['required', 'boolean'],
            'push_categories.orders' => ['required', 'boolean'],
            'push_categories.offers' => ['required', 'boolean'],
            'push_categories.announcements' => ['required', 'boolean'],
        ]);

        $existing = PlatformSetting::pushSettings();
        $publicKey = $existing['vapid_public_key'];
        $privateEncrypted = $existing['vapid_private_key_encrypted'];

        if ((bool) $data['enabled'] && (! $publicKey || ! $privateEncrypted)) {
            $pair = $webPush->generateVapidKeyPair();
            $publicKey = $pair['public_key'];
            $privateEncrypted = Crypt::encryptString($pair['private_key_pem']);
        }

        $payload = [
            'enabled' => (bool) $data['enabled'],
            'subject' => trim((string) $data['subject']),
            'vapid_public_key' => $publicKey,
            'vapid_private_key_encrypted' => $privateEncrypted,
            'default_ttl_seconds' => (int) $data['default_ttl_seconds'],
            'default_urgency' => (string) $data['default_urgency'],
            'default_icon_url' => trim((string) $data['default_icon_url']),
            'default_badge_url' => trim((string) $data['default_badge_url']),
            'push_categories' => [
                'messages' => (bool) $data['push_categories']['messages'],
                'orders' => (bool) $data['push_categories']['orders'],
                'offers' => (bool) $data['push_categories']['offers'],
                'announcements' => (bool) $data['push_categories']['announcements'],
            ],
        ];

        PlatformSetting::setValue('push_settings', $payload);

        $audit->log(
            action: 'communications.push_settings_updated',
            summary: $payload['enabled'] ? 'Enabled and updated Web Push engine configuration' : 'Disabled global Web Push engine',
            actor: $actor,
            metadata: [
                'enabled' => $payload['enabled'],
                'default_urgency' => $payload['default_urgency'],
                'default_ttl_seconds' => $payload['default_ttl_seconds'],
                'push_categories' => $payload['push_categories'],
            ],
        );

        return back()->with('success', __('Web Push configuration updated.'));
    }

    public function generateVapidKeys(
        Request $request,
        WebPushService $webPush,
        AuditLogger $audit,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        $deactivateExisting = $request->boolean('deactivate_existing', true);

        $pair = $webPush->generateVapidKeyPair();
        $existing = PlatformSetting::pushSettings();

        PlatformSetting::setValue('push_settings', [
            ...$existing,
            'vapid_public_key' => $pair['public_key'],
            'vapid_private_key_encrypted' => Crypt::encryptString($pair['private_key_pem']),
        ]);

        $deactivated = 0;
        if ($deactivateExisting) {
            $deactivated = PushSubscription::query()
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'last_error' => 'Deactivated after admin VAPID key rotation.',
                ]);
        }

        $audit->log(
            action: 'communications.vapid_rotated',
            summary: "Generated fresh ECDSA P-256 VAPID keys (deactivated {$deactivated} prior subscriptions)",
            actor: $actor,
            metadata: ['deactivated_subscriptions' => $deactivated],
        );

        return back()->with('success', __('Generated fresh ECDSA P-256 VAPID keys cleanly.'));
    }

    public function testDevice(
        Request $request,
        PushSubscription $subscription,
        WebPushService $webPush,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        $res = $webPush->sendToSubscription(
            subscription: $subscription,
            payload: [
                'title' => 'Mitlance Admin Diagnostic Push',
                'body' => "Admin push verification triggered by {$actor->name}.",
                'url' => route('notifications.edit'),
                'tag' => 'hirely-admin-test',
            ],
            urgency: 'high',
        );

        return $res['success']
            ? back()->with('success', "Delivered diagnostic push to device #{$subscription->id} (HTTP {$res['status_code']}).")
            : back()->with('error', "Push delivery failed for device #{$subscription->id}: {$res['error']}");
    }

    public function revokeDevice(
        Request $request,
        PushSubscription $subscription,
        AuditLogger $audit,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        $userId = $subscription->user_id;
        $label = $subscription->device_label ?? 'Web Device';
        $subscription->delete();

        $audit->log(
            action: 'communications.push_device_revoked',
            summary: "Revoked push subscription \"{$label}\" for user #{$userId}",
            actor: $actor,
        );

        return back()->with('success', __('Device push subscription revoked.'));
    }

    public function storeCampaign(
        Request $request,
        DispatchPushCampaignAction $dispatcher,
        AuditLogger $audit,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'body' => ['required', 'string', 'min:5', 'max:1000'],
            'action_url' => ['required', 'string', 'max:255'],
            'audience_type' => ['required', Rule::in(['all_subscribed', 'buyers', 'sellers', 'staff', 'specific_users'])],
            'specific_user_ids' => ['nullable', 'string', 'max:500'],
            'channels' => ['required', 'array'],
            'channels.push' => ['required', 'boolean'],
            'channels.in_app' => ['required', 'boolean'],
            'channels.email' => ['required', 'boolean'],
            'urgency' => ['required', Rule::in(['very-low', 'low', 'normal', 'high'])],
            'dispatch_mode' => ['required', Rule::in(['now', 'schedule', 'draft'])],
            'scheduled_at' => ['nullable', 'required_if:dispatch_mode,schedule', 'date', 'after:now'],
        ]);

        if (! $data['channels']['push'] && ! $data['channels']['in_app'] && ! $data['channels']['email']) {
            return back()->withErrors(['channels' => 'Select at least one delivery channel (Push, In-App, or Email).']);
        }

        $parsedIds = [];
        if ($data['audience_type'] === 'specific_users' && ! empty($data['specific_user_ids'])) {
            $parsedIds = array_values(array_unique(array_filter(
                array_map('intval', preg_split('/[\s,;]+/', (string) $data['specific_user_ids']) ?: []),
                fn (int $id) => $id > 0,
            )));
        }

        if ($data['audience_type'] === 'specific_users' && $parsedIds === []) {
            return back()->withErrors(['specific_user_ids' => 'Provide at least one valid numeric user ID for targeted campaigns.']);
        }

        $status = match ($data['dispatch_mode']) {
            'schedule' => 'scheduled',
            default => 'draft',
        };

        $campaign = PushCampaign::query()->create([
            'created_by' => $actor->id,
            'title' => trim((string) $data['title']),
            'body' => trim((string) $data['body']),
            'action_url' => trim((string) $data['action_url']),
            'audience_type' => (string) $data['audience_type'],
            'audience_filter' => $parsedIds !== [] ? ['user_ids' => $parsedIds] : null,
            'channels' => [
                'push' => (bool) $data['channels']['push'],
                'in_app' => (bool) $data['channels']['in_app'],
                'email' => (bool) $data['channels']['email'],
            ],
            'urgency' => (string) $data['urgency'],
            'status' => $status,
            'scheduled_at' => $data['dispatch_mode'] === 'schedule' ? CarbonImmutable::parse((string) $data['scheduled_at']) : null,
        ]);

        $campaign->forceFill([
            'target_count' => $dispatcher->audienceQuery($campaign)->count(),
        ])->save();

        if ($data['dispatch_mode'] === 'now') {
            $campaign = $dispatcher->handle($campaign, $actor);

            return back()->with('success', "Campaign \"{$campaign->title}\" dispatched to {$campaign->target_count} user(s).");
        }

        $audit->log(
            action: 'push_campaign.created',
            summary: "Created {$status} campaign \"{$campaign->title}\" (est. {$campaign->target_count} targets)",
            actor: $actor,
            auditable: $campaign,
        );

        return back()->with('success', $status === 'scheduled'
            ? "Campaign \"{$campaign->title}\" scheduled cleanly."
            : "Campaign \"{$campaign->title}\" saved as draft.");
    }

    public function dispatchCampaign(
        Request $request,
        PushCampaign $campaign,
        DispatchPushCampaignAction $dispatcher,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        if (! in_array($campaign->status, ['draft', 'scheduled'], true)) {
            return back()->with('error', "Campaign status \"{$campaign->status}\" cannot be re-dispatched.");
        }

        $updated = $dispatcher->handle($campaign, $actor);

        return back()->with('success', "Campaign \"{$updated->title}\" dispatched ({$updated->status}).");
    }

    public function cancelCampaign(
        Request $request,
        PushCampaign $campaign,
        AuditLogger $audit,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        if (! in_array($campaign->status, ['draft', 'scheduled'], true)) {
            return back()->with('error', 'Only draft or scheduled campaigns can be cancelled.');
        }

        $campaign->forceFill(['status' => 'cancelled'])->save();

        $audit->log(
            action: 'push_campaign.cancelled',
            summary: "Cancelled campaign \"{$campaign->title}\"",
            actor: $actor,
            auditable: $campaign,
        );

        return back()->with('success', __("Cancelled campaign \"{$campaign->title}\"."));
    }

    public function runDueCampaigns(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CommunicationsManage->value), 403);

        Artisan::call('app:dispatch-scheduled-campaigns');

        return back()->with('success', trim(Artisan::output()) ?: 'Processed due scheduled campaigns.');
    }
}
