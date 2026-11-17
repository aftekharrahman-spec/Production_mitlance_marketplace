import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { Download, Laptop, LogOut, ShieldCheck } from 'lucide-react';

interface SessionRow {
    id: string;
    ip_address: string | null;
    user_agent: string | null;
    is_current: boolean;
    last_active: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Privacy & Data',
        href: '/settings/privacy',
    },
];

export default function PrivacySettings({ sessions, sessionDriver }: { sessions: SessionRow[]; sessionDriver: string }) {
    const form = useForm({
        password: '',
    });

    const logoutOthers = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('privacy.sessions.logout'), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Privacy & GDPR Data" />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title="Personal Data Export (GDPR)"
                        description="Download a machine-readable JSON copy of your Mitlance profile, orders, contracts, invoices, reviews, and support tickets."
                    />

                    <Card>
                        <CardContent className="flex flex-wrap items-center justify-between gap-4 p-4">
                            <div className="flex items-start gap-3">
                                <ShieldCheck className="mt-0.5 size-5 shrink-0 text-emerald-500" />
                                <div className="space-y-0.5 text-xs">
                                    <p className="font-semibold">Portable JSON Archive</p>
                                    <p className="text-muted-foreground">
                                        Generated live without exposing internal moderation notes or encrypted credentials.
                                    </p>
                                </div>
                            </div>
                            <Button size="sm" asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                <a href={route('privacy.export')}>
                                    <Download className="size-4" /> Export My Data (JSON)
                                </a>
                            </Button>
                        </CardContent>
                    </Card>

                    <div className="text-muted-foreground flex flex-wrap gap-3 text-xs">
                        <Link href={route('pages.show', 'privacy')} className="hover:text-foreground underline">
                            Privacy Policy
                        </Link>
                        <Link href={route('pages.show', 'terms')} className="hover:text-foreground underline">
                            Terms of Service
                        </Link>
                    </div>
                </div>

                <div className="space-y-6 border-t pt-6">
                    <HeadingSmall
                        title="Active Browser Sessions"
                        description="Inspect active sessions and sign out other devices across your account."
                    />

                    {sessionDriver === 'database' && sessions.length > 0 ? (
                        <div className="space-y-2">
                            {sessions.map((s) => (
                                <Card key={s.id}>
                                    <CardContent className="flex items-center justify-between gap-3 p-3.5 text-xs">
                                        <div className="flex min-w-0 items-center gap-2.5">
                                            <Laptop className="text-muted-foreground size-4 shrink-0" />
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">{s.user_agent ?? 'Browser Session'}</p>
                                                <p className="text-muted-foreground">
                                                    IP: {s.ip_address ?? 'Unknown'} · Active: {new Date(s.last_active).toLocaleString()}
                                                </p>
                                            </div>
                                        </div>
                                        {s.is_current && <Badge variant="secondary">This device</Badge>}
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    ) : (
                        <p className="text-muted-foreground text-xs">Current browser session active ({sessionDriver} driver).</p>
                    )}

                    <form onSubmit={logoutOthers} className="space-y-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="logout_password" className="text-xs">
                                Confirm Password to Sign Out Other Sessions
                            </Label>
                            <Input
                                id="logout_password"
                                type="password"
                                required
                                value={form.data.password}
                                onChange={(e) => form.setData('password', e.target.value)}
                                placeholder="Current password"
                            />
                            <InputError message={form.errors.password} />
                        </div>
                        <Button type="submit" variant="outline" size="sm" disabled={form.processing}>
                            <LogOut className="size-3.5" /> Sign Out Other Browser Sessions
                        </Button>
                    </form>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
