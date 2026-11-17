import HeadingSmall from '@/components/heading-small';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useWebPush } from '@/hooks/use-web-push';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { BellRing, Laptop, Send, Trash2 } from 'lucide-react';
import { toast } from 'sonner';

type PreferenceForm = {
    in_app_messages: boolean;
    email_messages: boolean;
    push_messages: boolean;
    in_app_orders: boolean;
    email_orders: boolean;
    push_orders: boolean;
    in_app_offers: boolean;
    email_offers: boolean;
    push_offers: boolean;
    in_app_announcements: boolean;
    email_announcements: boolean;
    push_announcements: boolean;
};

interface SubscriptionRow {
    id: number;
    endpoint: string;
    device_label: string;
    browser_name: string;
    is_active: boolean;
    failure_count: number;
    last_pushed_at: string | null;
    created_at: string | null;
}

interface Props {
    preferences: PreferenceForm;
    pushConfig: {
        enabled: boolean;
        has_vapid_keys: boolean;
        vapid_public_key: string | null;
    };
    subscriptions: SubscriptionRow[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Notification Settings', href: '/settings/notifications' }];

export default function NotificationSettings({ preferences, pushConfig, subscriptions }: Props) {
    const { data, setData, put, processing, recentlySuccessful } = useForm<PreferenceForm>(preferences);
    const webPush = useWebPush();

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('notifications.update'), { preserveScroll: true });
    };

    const handleEnableBrowserPush = async () => {
        const res = await webPush.subscribe();
        if (res.ok) {
            toast.success('Browser push notifications activated on this device.');
            router.reload({ only: ['subscriptions'] });
        } else {
            toast.error(res.error ?? 'Could not activate browser push.');
        }
    };

    const handleDisableBrowserPush = async () => {
        const currentMatch = subscriptions.find((s) => s.endpoint === webPush.currentEndpoint);
        await webPush.unsubscribe(currentMatch?.id);
        toast.success('Browser push notifications disabled for this device.');
        router.reload({ only: ['subscriptions'] });
    };

    const groups: { key: 'messages' | 'orders' | 'offers' | 'announcements'; title: string; desc: string }[] = [
        { key: 'messages', title: 'Direct Messages', desc: '1:1 buyer & seller chat messages and attachment alerts.' },
        { key: 'orders', title: 'Orders & Deliveries', desc: 'Escrow funding, submitted deliverables, revisions, and completions.' },
        { key: 'offers', title: 'Custom Offers', desc: 'New custom offers received and offer acceptances.' },
        { key: 'announcements', title: 'Platform Updates & Announcements', desc: 'System-wide broadcasts, feature updates, and policy advisories.' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Notification Settings" />

            <SettingsLayout>
                <div className="space-y-8">
                    {/* Browser Push Activation & Device Registry */}
                    <div className="space-y-4">
                        <HeadingSmall
                            title="Browser Push Notifications"
                            description="Receive instant Web Push notifications directly on desktop or mobile even when Mitlance tabs are closed."
                        />

                        <div className="space-y-4 rounded-xl border p-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex items-center gap-2.5">
                                    <BellRing className="text-brand-600 size-5 shrink-0" />
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <p className="text-sm font-semibold">This Device</p>
                                            {!pushConfig.enabled || !pushConfig.has_vapid_keys ? (
                                                <Badge variant="outline" className="text-[10px]">
                                                    Disabled by Admin
                                                </Badge>
                                            ) : !webPush.supported ? (
                                                <Badge variant="outline" className="text-[10px]">
                                                    Unsupported Browser
                                                </Badge>
                                            ) : webPush.isSubscribed ? (
                                                <Badge className="bg-emerald-600 text-[10px] text-white">Subscribed</Badge>
                                            ) : webPush.permission === 'denied' ? (
                                                <Badge variant="destructive" className="text-[10px]">
                                                    Blocked in Browser
                                                </Badge>
                                            ) : (
                                                <Badge variant="secondary" className="text-[10px]">
                                                    Not Subscribed
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="text-muted-foreground text-xs">
                                            {!pushConfig.enabled || !pushConfig.has_vapid_keys
                                                ? 'Administrators have disabled Web Push or have not generated VAPID keys yet.'
                                                : webPush.permission === 'denied'
                                                  ? 'Unblock notifications for this site inside your browser site settings.'
                                                  : 'One-click secure subscription protected via VAPID P-256.'}
                                        </p>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    {pushConfig.enabled && pushConfig.has_vapid_keys && webPush.supported && (
                                        <>
                                            {webPush.isSubscribed ? (
                                                <>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => router.post(route('push-subscriptions.test'))}
                                                    >
                                                        <Send className="size-3.5" /> Test Push
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={webPush.busy}
                                                        onClick={handleDisableBrowserPush}
                                                    >
                                                        Disable This Device
                                                    </Button>
                                                </>
                                            ) : (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={webPush.busy || webPush.permission === 'denied'}
                                                    onClick={handleEnableBrowserPush}
                                                    className="bg-brand-600 hover:bg-brand-700 text-white"
                                                >
                                                    <BellRing className="size-3.5" />
                                                    {webPush.busy ? 'Activating...' : 'Enable Push Alerts'}
                                                </Button>
                                            )}
                                        </>
                                    )}
                                </div>
                            </div>

                            {subscriptions.length > 0 && (
                                <div className="space-y-2 border-t pt-3">
                                    <p className="text-muted-foreground text-xs font-semibold uppercase">
                                        Registered Devices ({subscriptions.length})
                                    </p>
                                    <div className="divide-y rounded-lg border">
                                        {subscriptions.map((sub) => (
                                            <div key={sub.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-xs">
                                                <div className="flex items-center gap-2">
                                                    <Laptop className="text-muted-foreground size-4" />
                                                    <div>
                                                        <p className="font-medium">
                                                            {sub.device_label}{' '}
                                                            {sub.endpoint === webPush.currentEndpoint && (
                                                                <span className="text-brand-600 text-[10px] font-semibold">(Current)</span>
                                                            )}
                                                        </p>
                                                        <p className="text-muted-foreground text-[11px]">
                                                            {sub.browser_name} · {sub.is_active ? 'Active' : 'Expired'}
                                                            {sub.last_pushed_at
                                                                ? ` · Last delivered ${new Date(sub.last_pushed_at).toLocaleString()}`
                                                                : ''}
                                                        </p>
                                                    </div>
                                                </div>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    className="size-7 text-rose-600 hover:text-rose-700"
                                                    aria-label={`Remove ${sub.device_label}`}
                                                    onClick={() =>
                                                        router.delete(route('push-subscriptions.destroy', sub.id), { preserveScroll: true })
                                                    }
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Channel Preferences Matrix */}
                    <div className="space-y-6">
                        <HeadingSmall
                            title="Notification Preferences"
                            description="Choose whether you want real-time in-app bell alerts, SMTP emails, and browser push notifications per category."
                        />

                        <form onSubmit={handleSubmit} className="space-y-5">
                            {groups.map((grp) => {
                                const inAppKey = `in_app_${grp.key}` as keyof PreferenceForm;
                                const emailKey = `email_${grp.key}` as keyof PreferenceForm;
                                const pushKey = `push_${grp.key}` as keyof PreferenceForm;

                                return (
                                    <div key={grp.key} className="space-y-3 rounded-xl border p-4">
                                        <div>
                                            <p className="text-sm font-semibold">{grp.title}</p>
                                            <p className="text-muted-foreground text-xs">{grp.desc}</p>
                                        </div>

                                        <div className="grid gap-4 border-t pt-3 sm:grid-cols-3">
                                            <div className="flex items-center justify-between gap-2">
                                                <Label htmlFor={inAppKey} className="text-xs font-medium">
                                                    In-App Bell
                                                </Label>
                                                <Switch
                                                    id={inAppKey}
                                                    checked={data[inAppKey]}
                                                    onCheckedChange={(v) => setData(inAppKey, Boolean(v))}
                                                />
                                            </div>

                                            <div className="flex items-center justify-between gap-2">
                                                <Label htmlFor={emailKey} className="text-xs font-medium">
                                                    SMTP Email
                                                </Label>
                                                <Switch
                                                    id={emailKey}
                                                    checked={data[emailKey]}
                                                    onCheckedChange={(v) => setData(emailKey, Boolean(v))}
                                                />
                                            </div>

                                            <div className="flex items-center justify-between gap-2">
                                                <Label htmlFor={pushKey} className="text-xs font-medium">
                                                    Web Push
                                                </Label>
                                                <Switch id={pushKey} checked={data[pushKey]} onCheckedChange={(v) => setData(pushKey, Boolean(v))} />
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}

                            <div className="flex items-center gap-4">
                                <Button type="submit" disabled={processing}>
                                    Save Preferences
                                </Button>
                                {recentlySuccessful && <p className="text-muted-foreground text-xs">Saved</p>}
                            </div>
                        </form>
                    </div>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
