import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useWebPush } from '@/hooks/use-web-push';
import { readCsrfHeaders } from '@/lib/csrf';
import { cn } from '@/lib/utils';
import { type NotificationItem, type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { Bell, BellRing, CheckCheck, Settings } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';

export function NotificationsDropdown() {
    const { auth, unreadCounts, recentNotifications } = usePage<SharedData>().props;
    const [unread, setUnread] = useState<number>(unreadCounts?.notifications ?? 0);
    const [items, setItems] = useState<NotificationItem[]>(recentNotifications ?? []);
    const webPush = useWebPush();

    useEffect(() => {
        setUnread(unreadCounts?.notifications ?? 0);
    }, [unreadCounts?.notifications]);

    useEffect(() => {
        setItems(recentNotifications ?? []);
    }, [recentNotifications]);

    useEffect(() => {
        if (!auth?.user) return;
        const timer = window.setInterval(async () => {
            try {
                const res = await fetch(route('notifications.summary'), { headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                const json = await res.json();
                setUnread(Number(json.unread_notifications ?? 0));
                if (Array.isArray(json.items)) {
                    setItems(json.items);
                }
            } catch {
                // ignore transient network errors during background polling
            }
        }, 15000);

        return () => window.clearInterval(timer);
    }, [auth?.user]);

    if (!auth?.user) {
        return null;
    }

    const handleOpenNotification = async (item: NotificationItem) => {
        if (!item.read_at) {
            setUnread((n) => Math.max(0, n - 1));
            setItems((prev) => prev.map((x) => (x.id === item.id ? { ...x, read_at: new Date().toISOString() } : x)));
            try {
                await fetch(route('notifications.read', { notificationId: item.id }), {
                    method: 'POST',
                    headers: readCsrfHeaders(),
                });
            } catch {
                // ignore
            }
        }
        router.visit(item.action_url);
    };

    const handleMarkAllRead = async () => {
        setUnread(0);
        setItems((prev) => prev.map((x) => ({ ...x, read_at: x.read_at ?? new Date().toISOString() })));
        try {
            await fetch(route('notifications.read-all'), {
                method: 'POST',
                headers: readCsrfHeaders(),
            });
        } catch {
            // ignore
        }
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon" className="relative size-9" aria-label="Notifications">
                    <Bell className="size-4" />
                    {unread > 0 && (
                        <span className="bg-brand-600 absolute -end-0.5 -top-0.5 flex min-w-4 items-center justify-center rounded-full px-1 text-[10px] font-bold text-white">
                            {unread > 99 ? '99+' : unread}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>

            <DropdownMenuContent align="end" className="w-80">
                <DropdownMenuLabel className="flex items-center justify-between gap-2">
                    <span className="font-display text-sm font-bold">Notifications</span>
                    <div className="flex items-center gap-1">
                        {unread > 0 && (
                            <Button type="button" variant="ghost" size="sm" className="h-7 px-2 text-[11px]" onClick={handleMarkAllRead}>
                                <CheckCheck className="size-3.5" /> Mark all
                            </Button>
                        )}
                        <Button variant="ghost" size="icon" className="size-7" asChild title="Notification preferences">
                            <Link href={route('notifications.edit')}>
                                <Settings className="size-3.5" />
                            </Link>
                        </Button>
                    </div>
                </DropdownMenuLabel>
                <DropdownMenuSeparator />

                {webPush.enabled && webPush.supported && !webPush.isSubscribed && webPush.permission !== 'denied' && (
                    <div className="bg-muted/35 border-b px-3 py-2">
                        <button
                            type="button"
                            disabled={webPush.busy}
                            onClick={async () => {
                                const res = await webPush.subscribe();
                                if (res.ok) {
                                    toast.success('Browser push alerts enabled.');
                                } else if (res.error) {
                                    toast.error(res.error);
                                }
                            }}
                            className="text-brand-600 hover:text-brand-700 flex w-full items-center gap-2 text-start text-[11px] font-semibold"
                        >
                            <BellRing className="size-3.5 shrink-0" />
                            <span>{webPush.busy ? 'Activating push...' : 'Enable desktop / mobile push alerts'}</span>
                        </button>
                    </div>
                )}

                {items.length > 0 ? (
                    <div className="max-h-80 overflow-y-auto">
                        {items.map((item) => (
                            <DropdownMenuItem
                                key={item.id}
                                onClick={() => handleOpenNotification(item)}
                                className={cn('flex cursor-pointer flex-col items-start gap-1 py-2.5', !item.read_at && 'bg-brand-600/5')}
                            >
                                <div className="flex w-full items-center justify-between gap-2">
                                    <span className="truncate text-xs font-semibold">{item.title}</span>
                                    {!item.read_at && <span className="bg-brand-600 size-2 shrink-0 rounded-full" />}
                                </div>
                                <p className="text-muted-foreground line-clamp-2 text-[11px] leading-snug">{item.body}</p>
                            </DropdownMenuItem>
                        ))}
                    </div>
                ) : (
                    <div className="text-muted-foreground py-6 text-center text-xs">No notifications yet.</div>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
