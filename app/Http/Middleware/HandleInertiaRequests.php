<?php

namespace App\Http\Middleware;

use App\Actions\Support\ImpersonateUserAction;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Cache\MarketplaceCacheService;
use App\Services\CurrencyService;
use App\Services\LocaleService;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();
        $cache = app(MarketplaceCacheService::class);
        $navBadges = fn (): array => $user === null
            ? ['unreadCounts' => ['messages' => 0, 'notifications' => 0], 'recentNotifications' => []]
            : $cache->rememberUserBadges($user->id, function () use ($user): array {
                return [
                    'unreadCounts' => [
                        'messages' => $user->unreadMessagesCount(),
                        'notifications' => $user->unreadNotifications()->count(),
                    ],
                    'recentNotifications' => $user->notifications()
                        ->latest()
                        ->limit(10)
                        ->get()
                        ->map(function (DatabaseNotification $notification): array {
                            /** @var array<string, mixed> $data */
                            $data = $notification->data;

                            return [
                                'id' => $notification->id,
                                'category' => (string) ($data['category'] ?? 'orders'),
                                'title' => (string) ($data['title'] ?? 'Notification'),
                                'body' => (string) ($data['body'] ?? ''),
                                'action_url' => (string) ($data['action_url'] ?? '/dashboard'),
                                'action_label' => (string) ($data['action_label'] ?? 'View'),
                                'read_at' => $notification->read_at?->toIso8601String(),
                                'created_at' => $notification->created_at?->toIso8601String(),
                            ];
                        })->values()->all(),
                ];
            });

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'avatar' => $user->avatar,
                    'email_verified_at' => $user->email_verified_at,
                    'is_staff' => $user->is_staff,
                    'active_mode' => $user->active_mode->value,
                    'is_seller' => $user->isSeller(),
                    'bidcoin_balance' => $user->bidcoin_balance,
                    'connects_balance' => $user->connects_balance,
                    'locale' => $user->locale,
                    'timezone' => $user->timezone,
                    'created_at' => $user->created_at,
                    'updated_at' => $user->updated_at,
                ] : null,
                'roles' => fn () => $user?->getRoleNames()->values()->all() ?? [],
                'permissions' => fn () => $user?->getAllPermissions()->pluck('name')->values()->all() ?? [],
            ],
            'unreadCounts' => fn () => $navBadges()['unreadCounts'],
            'recentNotifications' => fn () => $navBadges()['recentNotifications'],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'currency' => fn () => app(CurrencyService::class)->inertiaPayload($request),
            'locale' => fn () => app(LocaleService::class)->inertiaPayload($request),
            'site' => fn () => PlatformSetting::siteSettings(),
            'seo' => fn () => PlatformSetting::seoSettings(),
            'featureFlags' => fn () => PlatformSetting::featureFlags(),
            'analytics' => fn () => PlatformSetting::analyticsSettings(),
            'push' => function (): array {
                $push = PlatformSetting::pushSettings();

                return [
                    'enabled' => $push['enabled'] && $push['vapid_public_key'] !== null,
                    'vapid_public_key' => $push['vapid_public_key'],
                ];
            },
            'impersonating' => fn () => $request->session()->has(ImpersonateUserAction::SESSION_IMPERSONATOR_ID) && $user ? [
                'active' => true,
                'impersonator_id' => (int) $request->session()->get(ImpersonateUserAction::SESSION_IMPERSONATOR_ID),
                'impersonator_name' => (string) $request->session()->get(ImpersonateUserAction::SESSION_IMPERSONATOR_NAME, 'Super Admin'),
                'target_name' => $user->name,
                'target_email' => $user->email,
            ] : null,
        ];
    }
}
