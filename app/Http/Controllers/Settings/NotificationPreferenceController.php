<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationPreferenceController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/notifications', [
            'preferences' => $user->notificationPreferences(),
            'pushConfig' => [
                'enabled' => PlatformSetting::pushSettings()['enabled'],
                'has_vapid_keys' => PlatformSetting::safePushSettings()['has_vapid_keys'],
                'vapid_public_key' => PlatformSetting::pushSettings()['vapid_public_key'],
            ],
            'subscriptions' => $user->pushSubscriptions()
                ->get()
                ->map(fn (PushSubscription $sub) => [
                    'id' => $sub->id,
                    'endpoint' => $sub->endpoint,
                    'device_label' => $sub->device_label ?? 'Web Device',
                    'browser_name' => $sub->browser_name ?? 'Web',
                    'is_active' => $sub->is_active,
                    'failure_count' => $sub->failure_count,
                    'last_pushed_at' => $sub->last_pushed_at?->toIso8601String(),
                    'created_at' => $sub->created_at?->toIso8601String(),
                ])
                ->values(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'in_app_messages' => ['required', 'boolean'],
            'email_messages' => ['required', 'boolean'],
            'in_app_orders' => ['required', 'boolean'],
            'email_orders' => ['required', 'boolean'],
            'in_app_offers' => ['required', 'boolean'],
            'email_offers' => ['required', 'boolean'],
            'in_app_announcements' => ['sometimes', 'boolean'],
            'email_announcements' => ['sometimes', 'boolean'],
            'push_messages' => ['sometimes', 'boolean'],
            'push_orders' => ['sometimes', 'boolean'],
            'push_offers' => ['sometimes', 'boolean'],
            'push_announcements' => ['sometimes', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $current = $user->notificationPreferences();

        $user->forceFill([
            'notification_preferences' => [
                'in_app_messages' => (bool) $data['in_app_messages'],
                'email_messages' => (bool) $data['email_messages'],
                'push_messages' => (bool) ($data['push_messages'] ?? $current['push_messages']),
                'in_app_orders' => (bool) $data['in_app_orders'],
                'email_orders' => (bool) $data['email_orders'],
                'push_orders' => (bool) ($data['push_orders'] ?? $current['push_orders']),
                'in_app_offers' => (bool) $data['in_app_offers'],
                'email_offers' => (bool) $data['email_offers'],
                'push_offers' => (bool) ($data['push_offers'] ?? $current['push_offers']),
                'in_app_announcements' => (bool) ($data['in_app_announcements'] ?? $current['in_app_announcements']),
                'email_announcements' => (bool) ($data['email_announcements'] ?? $current['email_announcements']),
                'push_announcements' => (bool) ($data['push_announcements'] ?? $current['push_announcements']),
            ],
        ])->save();

        return back()->with('success', __('Notification preferences saved.'));
    }
}
