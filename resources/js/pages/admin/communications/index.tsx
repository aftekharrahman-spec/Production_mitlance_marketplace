import { StatCard } from '@/components/dashboard/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useAuth } from '@/hooks/use-auth';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import {
    Activity,
    BellRing,
    CheckCircle2,
    Clock,
    Copy,
    KeyRound,
    Mail,
    Megaphone,
    Play,
    Radio,
    RefreshCw,
    Send,
    Server,
    ShieldAlert,
    Trash2,
    Users,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

interface SmtpSettingsProps {
    enabled: boolean;
    driver: 'smtp' | 'failover' | 'log' | 'sendmail';
    host: string;
    port: number;
    encryption: 'tls' | 'ssl' | 'none';
    username: string;
    has_password: boolean;
    from_address: string;
    from_name: string;
    reply_to_address: string | null;
    reply_to_name: string | null;
    timeout_seconds: number;
    verify_peer: boolean;
    global_email_enabled: boolean;
    email_categories: {
        messages: boolean;
        orders: boolean;
        offers: boolean;
        announcements: boolean;
    };
}

interface PushSettingsProps {
    enabled: boolean;
    subject: string;
    vapid_public_key: string | null;
    has_vapid_keys: boolean;
    default_ttl_seconds: number;
    default_urgency: 'very-low' | 'low' | 'normal' | 'high';
    default_icon_url: string;
    default_badge_url: string;
    push_categories: {
        messages: boolean;
        orders: boolean;
        offers: boolean;
        announcements: boolean;
    };
}

interface MailLogRow {
    id: number;
    mailer: string;
    recipient_email: string;
    subject: string;
    category: string;
    status: 'sent' | 'failed';
    latency_ms: number | null;
    error_message: string | null;
    created_at: string | null;
}

interface PushDeviceRow {
    id: number;
    user_id: number;
    user_name: string;
    user_email: string;
    user_username: string | null;
    device_label: string;
    browser_name: string;
    is_active: boolean;
    failure_count: number;
    last_error: string | null;
    last_pushed_at: string | null;
    created_at: string | null;
}

interface CampaignRow {
    id: number;
    title: string;
    body: string;
    action_url: string;
    audience_type: string;
    channels: { push: boolean; in_app: boolean; email: boolean };
    urgency: string;
    status: string;
    creator_name: string;
    scheduled_at: string | null;
    sent_at: string | null;
    target_count: number;
    delivered_count: number;
    failed_count: number;
    in_app_count: number;
    email_count: number;
    created_at: string | null;
}

interface Props {
    overview: {
        active_subscriptions: number;
        subscribed_users: number;
        campaigns_sent: number;
        scheduled_campaigns: number;
        emails_sent_24h: number;
        emails_failed_24h: number;
    };
    smtpSettings: SmtpSettingsProps;
    pushSettings: PushSettingsProps;
    mailLogs: MailLogRow[];
    mailFilter: string;
    subscriptions: PushDeviceRow[];
    campaigns: CampaignRow[];
    audienceCounts: {
        all_subscribed: number;
        buyers: number;
        sellers: number;
        staff: number;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'SMTP & Push System', href: '/admin/communications' },
];

const SMTP_PRESETS = [
    { label: 'Mailpit Local', driver: 'smtp' as const, host: '127.0.0.1', port: 1025, encryption: 'none' as const },
    { label: 'Gmail SMTP', driver: 'smtp' as const, host: 'smtp.gmail.com', port: 587, encryption: 'tls' as const },
    { label: 'Amazon SES', driver: 'smtp' as const, host: 'email-smtp.us-east-1.amazonaws.com', port: 587, encryption: 'tls' as const },
    { label: 'Postmark', driver: 'smtp' as const, host: 'smtp.postmarkapp.com', port: 587, encryption: 'tls' as const },
    { label: 'Resend SMTP', driver: 'smtp' as const, host: 'smtp.resend.com', port: 465, encryption: 'ssl' as const },
    { label: 'Failover (SMTP→Log)', driver: 'failover' as const, host: '127.0.0.1', port: 587, encryption: 'tls' as const },
];

export default function AdminCommunicationsIndex({
    overview,
    smtpSettings,
    pushSettings,
    mailLogs,
    mailFilter,
    subscriptions,
    campaigns,
    audienceCounts,
}: Props) {
    const { user } = useAuth();
    const [tab, setTab] = useState<'overview' | 'smtp' | 'push' | 'campaigns'>('overview');
    const [testRecipient, setTestRecipient] = useState(user.email);
    const [testingSmtp, setTestingSmtp] = useState(false);
    const [deactivateOnRotate, setDeactivateOnRotate] = useState(true);

    const smtpForm = useForm({
        enabled: smtpSettings.enabled,
        driver: smtpSettings.driver,
        host: smtpSettings.host,
        port: smtpSettings.port,
        encryption: smtpSettings.encryption,
        username: smtpSettings.username,
        password: '',
        clear_password: false as boolean,
        from_address: smtpSettings.from_address,
        from_name: smtpSettings.from_name,
        reply_to_address: smtpSettings.reply_to_address ?? '',
        reply_to_name: smtpSettings.reply_to_name ?? '',
        timeout_seconds: smtpSettings.timeout_seconds,
        verify_peer: smtpSettings.verify_peer,
        global_email_enabled: smtpSettings.global_email_enabled,
        email_categories: smtpSettings.email_categories,
    });

    const pushForm = useForm({
        enabled: pushSettings.enabled,
        subject: pushSettings.subject,
        default_ttl_seconds: pushSettings.default_ttl_seconds,
        default_urgency: pushSettings.default_urgency,
        default_icon_url: pushSettings.default_icon_url,
        default_badge_url: pushSettings.default_badge_url,
        push_categories: pushSettings.push_categories,
    });

    const campaignForm = useForm({
        title: '',
        body: '',
        action_url: '/dashboard',
        audience_type: 'all_subscribed' as 'all_subscribed' | 'buyers' | 'sellers' | 'staff' | 'specific_users',
        specific_user_ids: '',
        channels: {
            push: true as boolean,
            in_app: true as boolean,
            email: false as boolean,
        },
        urgency: 'normal' as 'very-low' | 'low' | 'normal' | 'high',
        dispatch_mode: 'now' as 'now' | 'schedule' | 'draft',
        scheduled_at: '',
    });

    const handleTestSmtp = (e: React.FormEvent) => {
        e.preventDefault();
        setTestingSmtp(true);
        router.post(
            route('admin.communications.smtp.test'),
            {
                recipient_email: testRecipient,
                driver: smtpForm.data.driver,
                host: smtpForm.data.host,
                port: smtpForm.data.port,
                encryption: smtpForm.data.encryption,
                username: smtpForm.data.username,
                password: smtpForm.data.password,
                from_address: smtpForm.data.from_address,
                from_name: smtpForm.data.from_name,
                timeout_seconds: smtpForm.data.timeout_seconds,
                verify_peer: smtpForm.data.verify_peer,
            },
            {
                preserveScroll: true,
                onFinish: () => setTestingSmtp(false),
            },
        );
    };

    const copyPublicKey = async () => {
        if (!pushSettings.vapid_public_key) return;
        try {
            await navigator.clipboard.writeText(pushSettings.vapid_public_key);
            toast.success('Copied VAPID public key to clipboard.');
        } catch {
            toast.error('Clipboard copy blocked in browser.');
        }
    };

    const total24h = overview.emails_sent_24h + overview.emails_failed_24h;
    const mailSuccessRate = total24h > 0 ? Math.round((overview.emails_sent_24h / total24h) * 100) : 100;

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="SMTP & Push System · Admin" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">SMTP Service &amp; Push Notification Center</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Control runtime SMTP transport credentials, inspect mail telemetry, rotate ECDSA P-256 VAPID keys, and broadcast
                            multi-channel Web Push campaigns.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant={smtpSettings.enabled ? 'default' : 'outline'} className="gap-1.5 text-xs">
                            <Mail className="size-3.5" />
                            SMTP {smtpSettings.enabled ? `${smtpSettings.driver.toUpperCase()} Live` : 'Env Fallback'}
                        </Badge>
                        <Badge variant={pushSettings.enabled && pushSettings.has_vapid_keys ? 'default' : 'outline'} className="gap-1.5 text-xs">
                            <BellRing className="size-3.5" />
                            Push {pushSettings.enabled && pushSettings.has_vapid_keys ? 'Active' : 'Standby'}
                        </Badge>
                    </div>
                </div>

                <div className="flex flex-wrap gap-2">
                    {[
                        { key: 'overview', label: 'Overview', icon: Activity },
                        { key: 'smtp', label: 'SMTP Service & Mail Logs', icon: Server },
                        { key: 'push', label: `Web Push & Devices (${overview.active_subscriptions})`, icon: BellRing },
                        { key: 'campaigns', label: `Push Campaigns (${campaigns.length})`, icon: Megaphone },
                    ].map((t) => {
                        const Icon = t.icon;
                        return (
                            <Button
                                key={t.key}
                                type="button"
                                size="sm"
                                variant={tab === t.key ? 'default' : 'outline'}
                                onClick={() => setTab(t.key as typeof tab)}
                            >
                                <Icon className="size-3.5" /> {t.label}
                            </Button>
                        );
                    })}
                </div>

                {tab === 'overview' && (
                    <div className="space-y-6">
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <StatCard label="Active Push Devices" value={overview.active_subscriptions} icon={BellRing} accent="brand" />
                            <StatCard label="Subscribed Accounts" value={overview.subscribed_users} icon={Users} accent="emerald" />
                            <StatCard label="Emails Delivered (24h)" value={overview.emails_sent_24h} icon={Mail} accent="amber" />
                            <StatCard label="Campaigns Dispatched" value={overview.campaigns_sent} icon={Megaphone} accent="brand" />
                        </div>

                        <div className="grid gap-6 lg:grid-cols-2">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Server className="text-brand-600 size-4" /> Runtime Mail Transport Health
                                    </CardTitle>
                                    <CardDescription>Encrypted database configuration overrides .env seamlessly without restarts.</CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-3 text-sm">
                                    <div className="flex items-center justify-between border-b py-2 text-xs">
                                        <span className="text-muted-foreground">Active Mode</span>
                                        <span className="font-semibold">
                                            {smtpSettings.enabled ? `Runtime (${smtpSettings.driver})` : 'Environment Default'}
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between border-b py-2 text-xs">
                                        <span className="text-muted-foreground">SMTP Endpoint</span>
                                        <span className="font-mono font-semibold">
                                            {smtpSettings.host}:{smtpSettings.port} ({smtpSettings.encryption.toUpperCase()})
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between border-b py-2 text-xs">
                                        <span className="text-muted-foreground">24h Delivery Health</span>
                                        <span className="font-semibold text-emerald-600 dark:text-emerald-400">
                                            {mailSuccessRate}% ({overview.emails_sent_24h} sent · {overview.emails_failed_24h} failed)
                                        </span>
                                    </div>
                                    <div className="pt-2">
                                        <Button type="button" size="sm" variant="outline" onClick={() => setTab('smtp')}>
                                            Configure &amp; Test SMTP
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Radio className="size-4 text-emerald-600" /> Web Push Engine &amp; VAPID Status
                                    </CardTitle>
                                    <CardDescription>RFC 8291 (aes128gcm) encryption &amp; RFC 8292 ES256 VAPID signing.</CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-3 text-sm">
                                    <div className="flex items-center justify-between border-b py-2 text-xs">
                                        <span className="text-muted-foreground">Push Channel Engine</span>
                                        <Badge variant={pushSettings.enabled ? 'default' : 'secondary'}>
                                            {pushSettings.enabled ? 'Enabled' : 'Disabled'}
                                        </Badge>
                                    </div>
                                    <div className="flex items-center justify-between border-b py-2 text-xs">
                                        <span className="text-muted-foreground">VAPID P-256 Keypair</span>
                                        <span className="font-semibold">
                                            {pushSettings.has_vapid_keys ? 'Configured & Encrypted' : 'Not Generated'}
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between border-b py-2 text-xs">
                                        <span className="text-muted-foreground">Audience Reach</span>
                                        <span className="font-semibold">
                                            {audienceCounts.all_subscribed} Push · {audienceCounts.buyers} Buyers · {audienceCounts.sellers} Sellers
                                        </span>
                                    </div>
                                    <div className="flex flex-wrap gap-2 pt-2">
                                        <Button type="button" size="sm" variant="outline" onClick={() => setTab('push')}>
                                            Manage Push &amp; Keys
                                        </Button>
                                        <Button type="button" size="sm" className="bg-brand-600 text-white" onClick={() => setTab('campaigns')}>
                                            <Send className="size-3.5" /> Launch Campaign
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                )}

                {tab === 'smtp' && (
                    <div className="space-y-6">
                        <div className="grid gap-6 lg:grid-cols-12">
                            <Card className="lg:col-span-8">
                                <CardHeader>
                                    <CardTitle className="text-base">SMTP Transport &amp; Global Email Policy</CardTitle>
                                    <CardDescription>
                                        Credentials are encrypted via Laravel AES-256 Crypt and applied immediately to web and queue workers.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span className="text-muted-foreground text-xs font-medium">Quick Presets:</span>
                                        {SMTP_PRESETS.map((preset) => (
                                            <Button
                                                key={preset.label}
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                className="h-7 text-[11px]"
                                                onClick={() =>
                                                    smtpForm.setData({
                                                        ...smtpForm.data,
                                                        driver: preset.driver,
                                                        host: preset.host,
                                                        port: preset.port,
                                                        encryption: preset.encryption,
                                                    })
                                                }
                                            >
                                                {preset.label}
                                            </Button>
                                        ))}
                                    </div>

                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            smtpForm.put(route('admin.communications.smtp.update'), {
                                                preserveScroll: true,
                                                onSuccess: () => smtpForm.setData('password', ''),
                                            });
                                        }}
                                        className="space-y-4 text-sm"
                                    >
                                        <div className="bg-muted/40 flex flex-wrap gap-6 rounded-xl border p-3 text-xs">
                                            <label className="flex items-center gap-2 font-medium">
                                                <Checkbox
                                                    checked={smtpForm.data.enabled}
                                                    onCheckedChange={(v) => smtpForm.setData('enabled', Boolean(v))}
                                                />
                                                Enable Dynamic Admin SMTP Override
                                            </label>
                                            <label className="flex items-center gap-2 font-medium">
                                                <Checkbox
                                                    checked={smtpForm.data.global_email_enabled}
                                                    onCheckedChange={(v) => smtpForm.setData('global_email_enabled', Boolean(v))}
                                                />
                                                Global Notification Emails Active
                                            </label>
                                        </div>

                                        <div className="grid gap-3 sm:grid-cols-4">
                                            <div className="space-y-1">
                                                <Label className="text-xs">Driver</Label>
                                                <select
                                                    value={smtpForm.data.driver}
                                                    onChange={(e) => smtpForm.setData('driver', e.target.value as SmtpSettingsProps['driver'])}
                                                    className="border-input bg-background h-9 w-full rounded-md border px-3 text-xs"
                                                >
                                                    <option value="smtp">SMTP</option>
                                                    <option value="failover">Failover (SMTP → Log)</option>
                                                    <option value="log">Log (Dev Safe)</option>
                                                    <option value="sendmail">Sendmail</option>
                                                </select>
                                            </div>
                                            <div className="space-y-1 sm:col-span-2">
                                                <Label className="text-xs">SMTP Host</Label>
                                                <Input
                                                    required
                                                    value={smtpForm.data.host}
                                                    onChange={(e) => smtpForm.setData('host', e.target.value)}
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">Port</Label>
                                                <Input
                                                    type="number"
                                                    required
                                                    value={smtpForm.data.port}
                                                    onChange={(e) => smtpForm.setData('port', Number(e.target.value))}
                                                />
                                            </div>
                                        </div>

                                        <div className="grid gap-3 sm:grid-cols-3">
                                            <div className="space-y-1">
                                                <Label className="text-xs">Encryption</Label>
                                                <select
                                                    value={smtpForm.data.encryption}
                                                    onChange={(e) =>
                                                        smtpForm.setData('encryption', e.target.value as SmtpSettingsProps['encryption'])
                                                    }
                                                    className="border-input bg-background h-9 w-full rounded-md border px-3 text-xs"
                                                >
                                                    <option value="tls">TLS (STARTTLS · 587)</option>
                                                    <option value="ssl">SSL/TLS (SMTPS · 465)</option>
                                                    <option value="none">None (Local / Plain)</option>
                                                </select>
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">Username / API Key</Label>
                                                <Input
                                                    value={smtpForm.data.username}
                                                    onChange={(e) => smtpForm.setData('username', e.target.value)}
                                                    placeholder="Optional for local relays"
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">
                                                    Password {smtpSettings.has_password ? '(Saved · leave blank to keep)' : ''}
                                                </Label>
                                                <Input
                                                    type="password"
                                                    value={smtpForm.data.password}
                                                    onChange={(e) => smtpForm.setData('password', e.target.value)}
                                                    placeholder={smtpSettings.has_password ? '••••••••••••' : 'Enter SMTP password'}
                                                />
                                            </div>
                                        </div>

                                        <div className="grid gap-3 sm:grid-cols-3">
                                            <div className="space-y-1">
                                                <Label className="text-xs">From Email Address</Label>
                                                <Input
                                                    type="email"
                                                    required
                                                    value={smtpForm.data.from_address}
                                                    onChange={(e) => smtpForm.setData('from_address', e.target.value)}
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">From Name</Label>
                                                <Input
                                                    required
                                                    value={smtpForm.data.from_name}
                                                    onChange={(e) => smtpForm.setData('from_name', e.target.value)}
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">Timeout (seconds)</Label>
                                                <Input
                                                    type="number"
                                                    min={5}
                                                    max={60}
                                                    value={smtpForm.data.timeout_seconds}
                                                    onChange={(e) => smtpForm.setData('timeout_seconds', Number(e.target.value))}
                                                />
                                            </div>
                                        </div>

                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <div className="space-y-1">
                                                <Label className="text-xs">Reply-To Address (optional)</Label>
                                                <Input
                                                    type="email"
                                                    value={smtpForm.data.reply_to_address}
                                                    onChange={(e) => smtpForm.setData('reply_to_address', e.target.value)}
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">Reply-To Name (optional)</Label>
                                                <Input
                                                    value={smtpForm.data.reply_to_name}
                                                    onChange={(e) => smtpForm.setData('reply_to_name', e.target.value)}
                                                />
                                            </div>
                                        </div>

                                        <div className="flex flex-wrap gap-4 border-t pt-3 text-xs">
                                            <label className="flex items-center gap-2">
                                                <Checkbox
                                                    checked={smtpForm.data.verify_peer}
                                                    onCheckedChange={(v) => smtpForm.setData('verify_peer', Boolean(v))}
                                                />
                                                Verify TLS Peer Certificate
                                            </label>
                                            {smtpSettings.has_password && (
                                                <label className="flex items-center gap-2 text-rose-600 dark:text-rose-400">
                                                    <Checkbox
                                                        checked={smtpForm.data.clear_password}
                                                        onCheckedChange={(v) => smtpForm.setData('clear_password', Boolean(v))}
                                                    />
                                                    Clear Saved Password
                                                </label>
                                            )}
                                        </div>

                                        <div className="space-y-2 rounded-xl border p-3 text-xs">
                                            <p className="font-semibold">System-Wide Email Category Overrides</p>
                                            <div className="grid gap-3 sm:grid-cols-4">
                                                {(['messages', 'orders', 'offers', 'announcements'] as const).map((cat) => (
                                                    <label key={cat} className="flex items-center gap-2 capitalize">
                                                        <Checkbox
                                                            checked={smtpForm.data.email_categories[cat]}
                                                            onCheckedChange={(v) =>
                                                                smtpForm.setData('email_categories', {
                                                                    ...smtpForm.data.email_categories,
                                                                    [cat]: Boolean(v),
                                                                })
                                                            }
                                                        />
                                                        {cat}
                                                    </label>
                                                ))}
                                            </div>
                                        </div>

                                        <Button type="submit" disabled={smtpForm.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                                            Save SMTP Configuration
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>

                            <Card className="lg:col-span-4">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Send className="text-brand-600 size-4" /> Send Diagnostic Test Email
                                    </CardTitle>
                                    <CardDescription>
                                        Tests current SMTP form settings immediately and records round-trip latency into Mail Logs.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form onSubmit={handleTestSmtp} className="space-y-3 text-sm">
                                        <div className="space-y-1">
                                            <Label className="text-xs">Recipient Email</Label>
                                            <Input type="email" required value={testRecipient} onChange={(e) => setTestRecipient(e.target.value)} />
                                        </div>
                                        <Button type="submit" disabled={testingSmtp} className="w-full" variant="secondary">
                                            <Send className="size-3.5" /> {testingSmtp ? 'Testing SMTP...' : 'Send Live Test Email'}
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        </div>

                        <Card>
                            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
                                <div>
                                    <CardTitle className="text-base">SMTP Delivery Telemetry ({mailLogs.length} recent)</CardTitle>
                                    <CardDescription>Auditable delivery history across test probes and platform notifications.</CardDescription>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    {(['all', 'sent', 'failed'] as const).map((status) => (
                                        <Button
                                            key={status}
                                            type="button"
                                            size="sm"
                                            variant={mailFilter === status ? 'default' : 'outline'}
                                            className="h-7 text-xs capitalize"
                                            onClick={() => router.get(route('admin.communications.index'), { mail_status: status })}
                                        >
                                            {status}
                                        </Button>
                                    ))}
                                    {mailLogs.length > 0 && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            className="h-7 text-xs text-rose-600"
                                            onClick={() => router.delete(route('admin.communications.mail-logs.clear'), { preserveScroll: true })}
                                        >
                                            <Trash2 className="size-3.5" /> Clear Logs
                                        </Button>
                                    )}
                                </div>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                {mailLogs.length > 0 ? (
                                    <table className="w-full text-start text-xs">
                                        <thead className="text-muted-foreground border-b">
                                            <tr>
                                                <th className="py-2 pe-4 font-semibold">Status</th>
                                                <th className="py-2 pe-4 font-semibold">Recipient</th>
                                                <th className="py-2 pe-4 font-semibold">Subject &amp; Category</th>
                                                <th className="py-2 pe-4 font-semibold">Mailer</th>
                                                <th className="py-2 pe-4 text-end font-semibold">Latency</th>
                                                <th className="py-2 font-semibold">Timestamp</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {mailLogs.map((log) => (
                                                <tr key={log.id}>
                                                    <td className="py-2.5 pe-4">
                                                        {log.status === 'sent' ? (
                                                            <Badge className="bg-emerald-600 text-[10px] text-white">
                                                                <CheckCircle2 className="size-3" /> Sent
                                                            </Badge>
                                                        ) : (
                                                            <Badge variant="destructive" className="text-[10px]">
                                                                <XCircle className="size-3" /> Failed
                                                            </Badge>
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 pe-4 font-mono">{log.recipient_email}</td>
                                                    <td className="py-2.5 pe-4">
                                                        <p className="font-medium">{log.subject}</p>
                                                        <p className="text-muted-foreground text-[11px]">Category: {log.category}</p>
                                                        {log.error_message && <p className="mt-0.5 text-[11px] text-rose-600">{log.error_message}</p>}
                                                    </td>
                                                    <td className="py-2.5 pe-4 uppercase">{log.mailer}</td>
                                                    <td className="py-2.5 pe-4 text-end font-mono">
                                                        {log.latency_ms !== null ? `${log.latency_ms}ms` : '—'}
                                                    </td>
                                                    <td className="text-muted-foreground py-2.5">
                                                        {log.created_at ? new Date(log.created_at).toLocaleString() : '—'}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                ) : (
                                    <p className="text-muted-foreground py-8 text-center text-sm">No SMTP delivery logs recorded yet.</p>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                )}

                {tab === 'push' && (
                    <div className="space-y-6">
                        <div className="grid gap-6 lg:grid-cols-12">
                            <Card className="lg:col-span-7">
                                <CardHeader>
                                    <CardTitle className="text-base">Web Push Engine Controls</CardTitle>
                                    <CardDescription>
                                        Control global browser push availability, delivery urgency, TTL, icons, and notification categories.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            pushForm.put(route('admin.communications.push.update'), { preserveScroll: true });
                                        }}
                                        className="space-y-4 text-sm"
                                    >
                                        <div className="bg-muted/40 rounded-xl border p-3 text-xs">
                                            <label className="flex items-center gap-2 font-semibold">
                                                <Checkbox
                                                    checked={pushForm.data.enabled}
                                                    onCheckedChange={(v) => pushForm.setData('enabled', Boolean(v))}
                                                />
                                                Enable Platform-Wide Browser Web Push (Auto-generates VAPID keys if missing)
                                            </label>
                                        </div>

                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <div className="space-y-1">
                                                <Label className="text-xs">VAPID Subject (`mailto:` or https URL)</Label>
                                                <Input
                                                    required
                                                    value={pushForm.data.subject}
                                                    onChange={(e) => pushForm.setData('subject', e.target.value)}
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">Default Urgency</Label>
                                                <select
                                                    value={pushForm.data.default_urgency}
                                                    onChange={(e) =>
                                                        pushForm.setData('default_urgency', e.target.value as PushSettingsProps['default_urgency'])
                                                    }
                                                    className="border-input bg-background h-9 w-full rounded-md border px-3 text-xs"
                                                >
                                                    <option value="very-low">Very Low</option>
                                                    <option value="low">Low</option>
                                                    <option value="normal">Normal</option>
                                                    <option value="high">High (Immediate Wakeup)</option>
                                                </select>
                                            </div>
                                        </div>

                                        <div className="grid gap-3 sm:grid-cols-3">
                                            <div className="space-y-1">
                                                <Label className="text-xs">Default TTL (seconds)</Label>
                                                <Input
                                                    type="number"
                                                    min={60}
                                                    max={2419200}
                                                    value={pushForm.data.default_ttl_seconds}
                                                    onChange={(e) => pushForm.setData('default_ttl_seconds', Number(e.target.value))}
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">Default Icon Path</Label>
                                                <Input
                                                    required
                                                    value={pushForm.data.default_icon_url}
                                                    onChange={(e) => pushForm.setData('default_icon_url', e.target.value)}
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">Badge Icon Path</Label>
                                                <Input
                                                    required
                                                    value={pushForm.data.default_badge_url}
                                                    onChange={(e) => pushForm.setData('default_badge_url', e.target.value)}
                                                />
                                            </div>
                                        </div>

                                        <div className="space-y-2 rounded-xl border p-3 text-xs">
                                            <p className="font-semibold">Global Push Event Categories</p>
                                            <div className="grid gap-3 sm:grid-cols-4">
                                                {(['messages', 'orders', 'offers', 'announcements'] as const).map((cat) => (
                                                    <label key={cat} className="flex items-center gap-2 capitalize">
                                                        <Checkbox
                                                            checked={pushForm.data.push_categories[cat]}
                                                            onCheckedChange={(v) =>
                                                                pushForm.setData('push_categories', {
                                                                    ...pushForm.data.push_categories,
                                                                    [cat]: Boolean(v),
                                                                })
                                                            }
                                                        />
                                                        {cat}
                                                    </label>
                                                ))}
                                            </div>
                                        </div>

                                        <Button type="submit" disabled={pushForm.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                                            Save Push Configuration
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>

                            <Card className="lg:col-span-5">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <KeyRound className="text-brand-600 size-4" /> VAPID P-256 Cryptographic Keys
                                    </CardTitle>
                                    <CardDescription>
                                        ECDSA P-256 keypair used to authenticate Web Push payloads. Private keys stay encrypted on server.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4 text-xs">
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Public Application Server Key</Label>
                                        <div className="flex items-center gap-2">
                                            <Input
                                                readOnly
                                                value={pushSettings.vapid_public_key ?? 'Not generated yet'}
                                                className="font-mono text-[11px]"
                                            />
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="outline"
                                                disabled={!pushSettings.vapid_public_key}
                                                onClick={copyPublicKey}
                                            >
                                                <Copy className="size-3.5" />
                                            </Button>
                                        </div>
                                    </div>

                                    <div className="bg-muted/40 flex items-start gap-2 rounded-lg border p-3">
                                        <ShieldAlert className="mt-0.5 size-4 shrink-0 text-amber-500" />
                                        <p className="text-muted-foreground leading-relaxed">
                                            Rotating VAPID keys updates the server identity. Devices subscribed under prior keys must re-subscribe.
                                        </p>
                                    </div>

                                    <label className="flex items-center gap-2">
                                        <Checkbox checked={deactivateOnRotate} onCheckedChange={(v) => setDeactivateOnRotate(Boolean(v))} />
                                        Mark existing browser subscriptions inactive upon key rotation
                                    </label>

                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="w-full"
                                        onClick={() =>
                                            router.post(
                                                route('admin.communications.push.vapid'),
                                                { deactivate_existing: deactivateOnRotate },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <RefreshCw className="size-3.5" />
                                        {pushSettings.has_vapid_keys ? 'Rotate ECDSA P-256 Keys' : 'Generate VAPID Keys Now'}
                                    </Button>
                                </CardContent>
                            </Card>
                        </div>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Subscribed Browser Devices ({subscriptions.length})</CardTitle>
                                <CardDescription>
                                    Inspect registered client endpoints, push health, run diagnostics, or revoke access.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                {subscriptions.length > 0 ? (
                                    <table className="w-full text-start text-xs">
                                        <thead className="text-muted-foreground border-b">
                                            <tr>
                                                <th className="py-2 pe-4 font-semibold">User</th>
                                                <th className="py-2 pe-4 font-semibold">Device &amp; Browser</th>
                                                <th className="py-2 pe-4 font-semibold">Status</th>
                                                <th className="py-2 pe-4 font-semibold">Last Pushed</th>
                                                <th className="py-2 text-end font-semibold">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {subscriptions.map((sub) => (
                                                <tr key={sub.id}>
                                                    <td className="py-2.5 pe-4">
                                                        <p className="font-semibold">{sub.user_name}</p>
                                                        <p className="text-muted-foreground text-[11px]">{sub.user_email}</p>
                                                    </td>
                                                    <td className="py-2.5 pe-4">
                                                        <p className="font-medium">{sub.device_label}</p>
                                                        <p className="text-muted-foreground text-[11px]">{sub.browser_name}</p>
                                                    </td>
                                                    <td className="py-2.5 pe-4">
                                                        <Badge variant={sub.is_active ? 'default' : 'destructive'} className="text-[10px]">
                                                            {sub.is_active ? 'Active' : `Inactive (${sub.failure_count} err)`}
                                                        </Badge>
                                                        {sub.last_error && (
                                                            <p className="mt-1 max-w-xs truncate text-[11px] text-rose-600">{sub.last_error}</p>
                                                        )}
                                                    </td>
                                                    <td className="text-muted-foreground py-2.5 pe-4">
                                                        {sub.last_pushed_at ? new Date(sub.last_pushed_at).toLocaleString() : 'Never'}
                                                    </td>
                                                    <td className="py-2.5 text-end">
                                                        <div className="flex justify-end gap-1.5">
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7 text-[11px]"
                                                                onClick={() =>
                                                                    router.post(
                                                                        route('admin.communications.push.devices.test', sub.id),
                                                                        {},
                                                                        { preserveScroll: true },
                                                                    )
                                                                }
                                                            >
                                                                <Send className="size-3" /> Test
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 text-[11px] text-rose-600"
                                                                onClick={() =>
                                                                    router.delete(route('admin.communications.push.devices.revoke', sub.id), {
                                                                        preserveScroll: true,
                                                                    })
                                                                }
                                                            >
                                                                Revoke
                                                            </Button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                ) : (
                                    <p className="text-muted-foreground py-8 text-center text-sm">No browser push subscriptions registered yet.</p>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                )}

                {tab === 'campaigns' && (
                    <div className="grid gap-6 lg:grid-cols-12">
                        <Card className="lg:col-span-5">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Megaphone className="text-brand-600 size-4" /> Broadcast &amp; Targeted Push Composer
                                </CardTitle>
                                <CardDescription>
                                    Dispatch rich omnichannel notifications across Web Push, In-App Bell, and SMTP Email respecting user opt-outs.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        campaignForm.post(route('admin.communications.campaigns.store'), {
                                            preserveScroll: true,
                                            onSuccess: () => campaignForm.reset('title', 'body', 'specific_user_ids', 'scheduled_at'),
                                        });
                                    }}
                                    className="space-y-3.5 text-sm"
                                >
                                    <div className="space-y-1">
                                        <Label className="text-xs">Campaign Title</Label>
                                        <Input
                                            required
                                            placeholder="e.g. Zero-Commission Weekend Event"
                                            value={campaignForm.data.title}
                                            onChange={(e) => campaignForm.setData('title', e.target.value)}
                                        />
                                    </div>

                                    <div className="space-y-1">
                                        <Label className="text-xs">Message Body</Label>
                                        <Textarea
                                            required
                                            rows={3}
                                            placeholder="Concise message shown inside push banner and notification tray..."
                                            value={campaignForm.data.body}
                                            onChange={(e) => campaignForm.setData('body', e.target.value)}
                                        />
                                    </div>

                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="space-y-1">
                                            <Label className="text-xs">Click Target Path / URL</Label>
                                            <Input
                                                required
                                                value={campaignForm.data.action_url}
                                                onChange={(e) => campaignForm.setData('action_url', e.target.value)}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Push Urgency</Label>
                                            <select
                                                value={campaignForm.data.urgency}
                                                onChange={(e) => campaignForm.setData('urgency', e.target.value as typeof campaignForm.data.urgency)}
                                                className="border-input bg-background h-9 w-full rounded-md border px-3 text-xs"
                                            >
                                                <option value="normal">Normal</option>
                                                <option value="high">High</option>
                                                <option value="low">Low</option>
                                                <option value="very-low">Very Low</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div className="space-y-1">
                                        <Label className="text-xs">Target Audience</Label>
                                        <select
                                            value={campaignForm.data.audience_type}
                                            onChange={(e) =>
                                                campaignForm.setData('audience_type', e.target.value as typeof campaignForm.data.audience_type)
                                            }
                                            className="border-input bg-background h-9 w-full rounded-md border px-3 text-xs"
                                        >
                                            <option value="all_subscribed">All Active Push Subscribers ({audienceCounts.all_subscribed})</option>
                                            <option value="buyers">Buyers Only ({audienceCounts.buyers})</option>
                                            <option value="sellers">Verified &amp; Active Sellers ({audienceCounts.sellers})</option>
                                            <option value="staff">Platform Staff ({audienceCounts.staff})</option>
                                            <option value="specific_users">Specific User IDs</option>
                                        </select>
                                    </div>

                                    {campaignForm.data.audience_type === 'specific_users' && (
                                        <div className="space-y-1">
                                            <Label className="text-xs">Target User IDs (comma separated)</Label>
                                            <Input
                                                placeholder="e.g. 4, 5, 12"
                                                value={campaignForm.data.specific_user_ids}
                                                onChange={(e) => campaignForm.setData('specific_user_ids', e.target.value)}
                                            />
                                        </div>
                                    )}

                                    <div className="space-y-2 rounded-xl border p-3 text-xs">
                                        <p className="font-semibold">Delivery Channels</p>
                                        <div className="flex flex-wrap gap-4">
                                            <label className="flex items-center gap-2">
                                                <Checkbox
                                                    checked={campaignForm.data.channels.push}
                                                    onCheckedChange={(v) =>
                                                        campaignForm.setData('channels', { ...campaignForm.data.channels, push: Boolean(v) })
                                                    }
                                                />
                                                Web Push
                                            </label>
                                            <label className="flex items-center gap-2">
                                                <Checkbox
                                                    checked={campaignForm.data.channels.in_app}
                                                    onCheckedChange={(v) =>
                                                        campaignForm.setData('channels', { ...campaignForm.data.channels, in_app: Boolean(v) })
                                                    }
                                                />
                                                In-App Bell
                                            </label>
                                            <label className="flex items-center gap-2">
                                                <Checkbox
                                                    checked={campaignForm.data.channels.email}
                                                    onCheckedChange={(v) =>
                                                        campaignForm.setData('channels', { ...campaignForm.data.channels, email: Boolean(v) })
                                                    }
                                                />
                                                SMTP Email
                                            </label>
                                        </div>
                                    </div>

                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="space-y-1">
                                            <Label className="text-xs">Dispatch Mode</Label>
                                            <select
                                                value={campaignForm.data.dispatch_mode}
                                                onChange={(e) =>
                                                    campaignForm.setData('dispatch_mode', e.target.value as typeof campaignForm.data.dispatch_mode)
                                                }
                                                className="border-input bg-background h-9 w-full rounded-md border px-3 text-xs"
                                            >
                                                <option value="now">Send Immediately</option>
                                                <option value="schedule">Schedule For Later</option>
                                                <option value="draft">Save as Draft</option>
                                            </select>
                                        </div>
                                        {campaignForm.data.dispatch_mode === 'schedule' && (
                                            <div className="space-y-1">
                                                <Label className="text-xs">Schedule Time</Label>
                                                <Input
                                                    type="datetime-local"
                                                    required
                                                    value={campaignForm.data.scheduled_at}
                                                    onChange={(e) => campaignForm.setData('scheduled_at', e.target.value)}
                                                />
                                            </div>
                                        )}
                                    </div>

                                    <Button
                                        type="submit"
                                        disabled={campaignForm.processing}
                                        className="bg-brand-600 hover:bg-brand-700 w-full text-white"
                                    >
                                        <Send className="size-3.5" />
                                        {campaignForm.data.dispatch_mode === 'now'
                                            ? 'Dispatch Campaign Now'
                                            : campaignForm.data.dispatch_mode === 'schedule'
                                              ? 'Schedule Campaign'
                                              : 'Save Draft Campaign'}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <Card className="lg:col-span-7">
                            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2">
                                <div>
                                    <CardTitle className="text-base">Campaign Delivery History</CardTitle>
                                    <CardDescription>Real-time targets, delivered push telemetry, and scheduled queue actions.</CardDescription>
                                </div>
                                {overview.scheduled_campaigns > 0 && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(route('admin.communications.campaigns.run-due'), {}, { preserveScroll: true })}
                                    >
                                        <Clock className="size-3.5" /> Run Due Scheduled ({overview.scheduled_campaigns})
                                    </Button>
                                )}
                            </CardHeader>
                            <CardContent className="divide-y">
                                {campaigns.length > 0 ? (
                                    campaigns.map((c) => (
                                        <div key={c.id} className="space-y-2 py-3.5 text-xs">
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div className="space-y-0.5">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="text-sm font-bold">{c.title}</span>
                                                        <Badge
                                                            variant={
                                                                c.status === 'sent'
                                                                    ? 'default'
                                                                    : c.status === 'failed' || c.status === 'cancelled'
                                                                      ? 'destructive'
                                                                      : 'secondary'
                                                            }
                                                            className="text-[10px] capitalize"
                                                        >
                                                            {c.status}
                                                        </Badge>
                                                        <Badge variant="outline" className="text-[10px] capitalize">
                                                            {c.audience_type.replace('_', ' ')}
                                                        </Badge>
                                                    </div>
                                                    <p className="text-muted-foreground">{c.body}</p>
                                                    <p className="text-muted-foreground text-[11px]">
                                                        Target URL: <span className="font-mono">{c.action_url}</span> · By {c.creator_name}
                                                    </p>
                                                </div>

                                                {['draft', 'scheduled'].includes(c.status) && (
                                                    <div className="flex gap-1.5">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-7 text-[11px]"
                                                            onClick={() =>
                                                                router.post(
                                                                    route('admin.communications.campaigns.dispatch', c.id),
                                                                    {},
                                                                    { preserveScroll: true },
                                                                )
                                                            }
                                                        >
                                                            <Play className="size-3" /> Send Now
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            className="h-7 text-[11px] text-rose-600"
                                                            onClick={() =>
                                                                router.post(
                                                                    route('admin.communications.campaigns.cancel', c.id),
                                                                    {},
                                                                    { preserveScroll: true },
                                                                )
                                                            }
                                                        >
                                                            Cancel
                                                        </Button>
                                                    </div>
                                                )}
                                            </div>

                                            <div className="text-muted-foreground flex flex-wrap items-center gap-4 text-[11px]">
                                                <span>Targets: {c.target_count}</span>
                                                <span className={cn(c.delivered_count > 0 && 'font-semibold text-emerald-600')}>
                                                    Push Delivered: {c.delivered_count}
                                                </span>
                                                {c.failed_count > 0 && <span className="text-rose-600">Push Failed: {c.failed_count}</span>}
                                                <span>In-App: {c.in_app_count}</span>
                                                <span>Email: {c.email_count}</span>
                                                {c.scheduled_at && !c.sent_at && <span>Scheduled: {new Date(c.scheduled_at).toLocaleString()}</span>}
                                                {c.sent_at && <span>Sent: {new Date(c.sent_at).toLocaleString()}</span>}
                                            </div>
                                        </div>
                                    ))
                                ) : (
                                    <p className="text-muted-foreground py-8 text-center text-sm">No push or broadcast campaigns created yet.</p>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
