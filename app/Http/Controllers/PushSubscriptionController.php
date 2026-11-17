<?php

namespace App\Http\Controllers;

use App\Models\PlatformSetting;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Notifications\WebPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'endpoint' => ['required', 'url', 'max:1000'],
            'public_key' => ['required', 'string', 'max:255'],
            'auth_token' => ['required', 'string', 'max:255'],
            'content_encoding' => ['sometimes', 'string', 'max:20'],
            'device_label' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        $userAgent = (string) ($request->userAgent() ?? '');
        $browserName = $this->detectBrowser($userAgent);
        $deviceLabel = trim((string) ($data['device_label'] ?? '')) ?: "{$browserName} Browser";

        $subscription = PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint((string) $data['endpoint'])],
            [
                'user_id' => $user->id,
                'endpoint' => trim((string) $data['endpoint']),
                'public_key' => trim((string) $data['public_key']),
                'auth_token_encrypted' => Crypt::encryptString(trim((string) $data['auth_token'])),
                'content_encoding' => (string) ($data['content_encoding'] ?? 'aes128gcm'),
                'device_label' => mb_substr($deviceLabel, 0, 120),
                'browser_name' => $browserName,
                'user_agent' => $userAgent !== '' ? mb_substr($userAgent, 0, 255) : null,
                'is_active' => true,
                'failure_count' => 0,
                'last_error' => null,
            ],
        );

        return response()->json([
            'subscription' => [
                'id' => $subscription->id,
                'device_label' => $subscription->device_label,
                'browser_name' => $subscription->browser_name,
                'is_active' => $subscription->is_active,
                'created_at' => $subscription->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function sendSelfTest(Request $request, WebPushService $webPush): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $pushSettings = PlatformSetting::pushSettings();
        if (! $pushSettings['enabled'] || ! $pushSettings['vapid_public_key']) {
            $msg = 'Web Push notifications are currently disabled by platform administrators.';

            return $request->wantsJson()
                ? response()->json(['message' => $msg, 'sent' => 0, 'failed' => 0], 422)
                : back()->with('error', $msg);
        }

        $result = $webPush->sendToUser(
            user: $user,
            payload: [
                'title' => 'Mitlance Push Test',
                'body' => 'Your browser push channel is active and verified.',
                'url' => route('notifications.edit'),
                'tag' => 'hirely-self-test',
                'icon' => $pushSettings['default_icon_url'],
                'badge' => $pushSettings['default_badge_url'],
            ],
            urgency: 'high',
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return $result['sent'] > 0
            ? back()->with('success', "Sent test push to {$result['sent']} active device(s).")
            : back()->with('error', 'No active push devices delivered. Verify browser permissions or re-subscribe.');
    }

    public function destroy(Request $request, PushSubscription $subscription): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($subscription->user_id === $user->id, 403);

        $subscription->delete();

        if ($request->wantsJson()) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', __('Push device subscription removed.'));
    }

    private function detectBrowser(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Web',
        };
    }
}
