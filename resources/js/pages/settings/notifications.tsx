import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';

type PreferenceForm = {
    in_app_messages: boolean;
    email_messages: boolean;
    in_app_orders: boolean;
    email_orders: boolean;
    in_app_offers: boolean;
    email_offers: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Notification Settings', href: '/settings/notifications' }];

export default function NotificationSettings({ preferences }: { preferences: PreferenceForm }) {
    const { data, setData, put, processing, recentlySuccessful } = useForm<PreferenceForm>(preferences);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('notifications.update'), { preserveScroll: true });
    };

    const groups: { key: 'messages' | 'orders' | 'offers'; title: string; desc: string }[] = [
        { key: 'messages', title: 'Direct Messages', desc: '1:1 buyer & seller chat messages and attachment alerts.' },
        { key: 'orders', title: 'Orders & Deliveries', desc: 'Escrow funding, submitted deliverables, revisions, and completions.' },
        { key: 'offers', title: 'Custom Offers', desc: 'New custom offers received and offer acceptances.' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Notification Settings" />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title="Notification Preferences"
                        description="Choose whether you want real-time in-app bell alerts and email notifications per category."
                    />

                    <form onSubmit={handleSubmit} className="space-y-5">
                        {groups.map((grp) => {
                            const inAppKey = `in_app_${grp.key}` as keyof PreferenceForm;
                            const emailKey = `email_${grp.key}` as keyof PreferenceForm;

                            return (
                                <div key={grp.key} className="space-y-3 rounded-xl border p-4">
                                    <div>
                                        <p className="text-sm font-semibold">{grp.title}</p>
                                        <p className="text-muted-foreground text-xs">{grp.desc}</p>
                                    </div>

                                    <div className="grid gap-4 border-t pt-3 sm:grid-cols-2">
                                        <div className="flex items-center justify-between gap-3">
                                            <Label htmlFor={inAppKey} className="text-xs font-medium">
                                                In-App Bell Alerts
                                            </Label>
                                            <Switch id={inAppKey} checked={data[inAppKey]} onCheckedChange={(v) => setData(inAppKey, Boolean(v))} />
                                        </div>

                                        <div className="flex items-center justify-between gap-3">
                                            <Label htmlFor={emailKey} className="text-xs font-medium">
                                                Email Notifications
                                            </Label>
                                            <Switch id={emailKey} checked={data[emailKey]} onCheckedChange={(v) => setData(emailKey, Boolean(v))} />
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
            </SettingsLayout>
        </AppLayout>
    );
}
