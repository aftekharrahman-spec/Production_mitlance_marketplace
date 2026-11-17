<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $items = $user->notifications()
            ->latest()
            ->limit(12)
            ->get()
            ->map(function (DatabaseNotification $notification) {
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
            })
            ->values();

        return response()->json([
            'unread_notifications' => $user->unreadNotifications()->count(),
            'unread_messages' => $user->unreadMessagesCount(),
            'items' => $items,
        ]);
    }

    public function markRead(Request $request, string $notificationId): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->findOrFail($notificationId);
        $notification->markAsRead();

        if ($request->wantsJson()) {
            return response()->json(['unread_notifications' => $user->unreadNotifications()->count()]);
        }

        return back();
    }

    public function markAllRead(Request $request): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->unreadNotifications()->update(['read_at' => now()]);

        if ($request->wantsJson()) {
            return response()->json(['unread_notifications' => 0]);
        }

        return back()->with('success', __('All notifications marked as read.'));
    }
}
