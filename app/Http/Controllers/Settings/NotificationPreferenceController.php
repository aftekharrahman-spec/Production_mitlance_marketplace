<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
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
        ]);

        /** @var User $user */
        $user = $request->user();

        $user->forceFill([
            'notification_preferences' => [
                'in_app_messages' => (bool) $data['in_app_messages'],
                'email_messages' => (bool) $data['email_messages'],
                'in_app_orders' => (bool) $data['in_app_orders'],
                'email_orders' => (bool) $data['email_orders'],
                'in_app_offers' => (bool) $data['in_app_offers'],
                'email_offers' => (bool) $data['email_offers'],
            ],
        ])->save();

        return back()->with('success', __('Notification preferences saved.'));
    }
}
