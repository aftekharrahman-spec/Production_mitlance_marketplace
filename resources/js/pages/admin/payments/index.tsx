import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import {
    Activity,
    AlertTriangle,
    CheckCircle2,
    Copy,
    CreditCard,
    KeyRound,
    Lock,
    RefreshCw,
    ShieldCheck,
    Wallet,
    Webhook,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';

interface SafeStripeSettings {
    mode: 'sandbox' | 'stripe_test' | 'stripe_live';
    publishable_key: string | null;
    has_secret_key: boolean;
    secret_key_masked: string | null;
    has_webhook_secret: boolean;
    webhook_secret_masked: string | null;
    statement_descriptor: string;
    connect_payouts_enabled: boolean;
    connect_default_country: string;
    last_verified_at: string | null;
    last_verified_account_id: string | null;
    is_stripe_active: boolean;
    is_live_mode: boolean;
    is_connect_ready: boolean;
    using_env_secret_fallback: boolean;
}

interface Stats {
    verified_volume_cents: number;
    captured_count: number;
    pending_count: number;
    failed_count: number;
    webhooks_processed: number;
    webhooks_failed: number;
    verified_connect_sellers: number;
}

interface StripePaymentRow {
    id: number;
    purpose: string;
    order_number: string | null;
    buyer_name: string;
    buyer_username: string | null;
    buyer_email: string;
    amount_cents: number;
    refunded_cents: number;
    currency: string;
    status: string;
    status_label: string;
    provider_payment_id: string | null;
    provider_session_id: string | null;
    paid_at: string | null;
    created_at: string | null;
}

interface WebhookEventRow {
    id: number;
    event_id: string;
    event_type: string;
    status: string;
    payment_id: number | null;
    summary: string | null;
    error_message: string | null;
    processed_at: string | null;
    created_at: string | null;
}

interface ConnectionResult {
    ok: boolean;
    message?: string;
    verified_at?: string;
    account?: {
        account_id: string;
        business_name: string;
        email: string | null;
        country: string | null;
        default_currency: string;
        charges_enabled: boolean;
        payouts_enabled: boolean;
        livemode: boolean;
        available_usd_cents: number;
        pending_usd_cents: number;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'Stripe & Payments', href: '/admin/payments' },
];

const PAYMENT_STATUS_BADGE: Record<string, string> = {
    succeeded: 'border-emerald-500/30 bg-emerald-500/12 text-emerald-700 dark:text-emerald-300',
    pending: 'border-amber-500/30 bg-amber-500/12 text-amber-700 dark:text-amber-300',
    failed: 'border-rose-500/30 bg-rose-500/12 text-rose-700 dark:text-rose-300',
    refunded: 'border-sky-500/30 bg-sky-500/12 text-sky-700 dark:text-sky-300',
    partially_refunded: 'border-sky-500/30 bg-sky-500/12 text-sky-700 dark:text-sky-300',
};

const WEBHOOK_STATUS_BADGE: Record<string, string> = {
    processed: 'border-emerald-500/30 bg-emerald-500/12 text-emerald-700 dark:text-emerald-300',
    ignored: 'border-border bg-muted text-muted-foreground',
    failed: 'border-rose-500/30 bg-rose-500/12 text-rose-700 dark:text-rose-300',
};

export default function AdminPaymentsIndex({
    stripe,
    webhookUrl,
    requiredWebhookEvents,
    stats,
    recentPayments,
    recentWebhooks,
}: {
    stripe: SafeStripeSettings;
    webhookUrl: string;
    requiredWebhookEvents: { name: string; purpose: string }[];
    stats: Stats;
    recentPayments: StripePaymentRow[];
    recentWebhooks: WebhookEventRow[];
}) {
    const { formatUsd } = useCurrency();
    const [copiedWebhook, setCopiedWebhook] = useState(false);
    const [testingConnection, setTestingConnection] = useState(false);
    const [testResult, setTestResult] = useState<ConnectionResult | null>(null);
    const [activeLogTab, setActiveLogTab] = useState<'payments' | 'webhooks'>('payments');

    const form = useForm<{
        mode: 'sandbox' | 'stripe_test' | 'stripe_live';
        publishable_key: string;
        secret_key: string;
        webhook_secret: string;
        clear_secret_key: boolean;
        clear_webhook_secret: boolean;
        statement_descriptor: string;
        connect_payouts_enabled: boolean;
        connect_default_country: string;
    }>({
        mode: stripe.mode,
        publishable_key: stripe.publishable_key ?? '',
        secret_key: '',
        webhook_secret: '',
        clear_secret_key: false,
        clear_webhook_secret: false,
        statement_descriptor: stripe.statement_descriptor,
        connect_payouts_enabled: stripe.connect_payouts_enabled,
        connect_default_country: stripe.connect_default_country,
    });

    const submitSettings = (e: React.FormEvent) => {
        e.preventDefault();
        form.put(route('admin.payments.stripe.update'), {
            preserveScroll: true,
            onSuccess: () => {
                form.setData((prev) => ({
                    ...prev,
                    secret_key: '',
                    webhook_secret: '',
                    clear_secret_key: false,
                    clear_webhook_secret: false,
                }));
            },
        });
    };

    const copyWebhookUrl = async () => {
        try {
            await navigator.clipboard.writeText(webhookUrl);
            setCopiedWebhook(true);
            setTimeout(() => setCopiedWebhook(false), 2000);
        } catch {
            // Fallback ignored
        }
    };

    const runConnectionTest = async () => {
        setTestingConnection(true);
        setTestResult(null);
        try {
            const resp = await axios.post<ConnectionResult>(route('admin.payments.stripe.test'));
            setTestResult(resp.data);
        } catch (err) {
            if (axios.isAxiosError(err) && err.response?.data) {
                setTestResult(err.response.data as ConnectionResult);
            } else {
                setTestResult({ ok: false, message: 'Unable to reach Stripe API from server.' });
            }
        } finally {
            setTestingConnection(false);
        }
    };

    const modeBadge =
        stripe.mode === 'stripe_live' ? (
            <Badge className="bg-emerald-600 text-white">Live Production Stripe</Badge>
        ) : stripe.mode === 'stripe_test' ? (
            <Badge className="bg-indigo-600 text-white">Stripe Test Mode</Badge>
        ) : (
            <Badge variant="secondary">Sandbox Dev Mode</Badge>
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Stripe Payment Gateway & Payouts Control Center" />

            <div className="space-y-6 p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2.5">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Stripe Gateway &amp; Payouts Control Center</h1>
                            {modeBadge}
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Super Admin encrypted vault for official Stripe Checkout (Bidcoins, Connects, Gig Escrow Orders) and Stripe Connect
                            Express seller withdrawals.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('admin.withdrawals.index')}>
                                <Wallet className="size-4" />
                                Withdrawals Queue
                            </Link>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('admin.transactions.index')}>
                                <Activity className="size-4" />
                                Ledger Transactions
                            </Link>
                        </Button>
                    </div>
                </div>

                {/* KPI Strip */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">Verified Stripe Volume</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                {formatUsd(stats.verified_volume_cents)}
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs">{stats.captured_count} verified captures</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">Checkout Sessions</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold">
                                {stats.pending_count} <span className="text-muted-foreground text-sm font-medium">pending</span>
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs">{stats.failed_count} expired or declined</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">Signed Webhooks</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold text-indigo-600 dark:text-indigo-400">
                                {stats.webhooks_processed}
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs">
                                {stats.webhooks_failed > 0 ? `${stats.webhooks_failed} rejected / failed` : 'Zero signature errors'}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">Verified Connect Sellers</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold">{stats.verified_connect_sellers}</p>
                            <p className="text-muted-foreground mt-1 text-xs">
                                Auto payouts: {stripe.is_connect_ready ? 'Enabled' : 'Manual / Off'}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Main Grid */}
                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Left: Encrypted Credentials Vault + Connection Test */}
                    <div className="space-y-6 lg:col-span-7">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <KeyRound className="text-brand-500 size-5" />
                                    Encrypted Stripe Credentials Vault
                                </CardTitle>
                                <CardDescription>
                                    Enter your official Stripe API keys once. Secret keys are encrypted at rest with AES-256-CBC and never exposed
                                    back to the browser. All marketplace purchases settle directly into your connected Stripe account.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submitSettings} className="space-y-5">
                                    {/* Gateway Mode Selector */}
                                    <div className="space-y-2">
                                        <Label>Active Gateway Mode</Label>
                                        <div className="grid gap-3 sm:grid-cols-3">
                                            {[
                                                {
                                                    id: 'sandbox' as const,
                                                    title: 'Sandbox Mode',
                                                    desc: 'Local dev & QA testing without charging cards.',
                                                    tone: 'border-border',
                                                },
                                                {
                                                    id: 'stripe_test' as const,
                                                    title: 'Stripe Test Mode',
                                                    desc: 'Real Stripe Checkout using pk_test_ & sk_test_ keys.',
                                                    tone: 'border-indigo-500/40',
                                                },
                                                {
                                                    id: 'stripe_live' as const,
                                                    title: 'Stripe Live Production',
                                                    desc: 'Live cards settled straight into your Stripe account.',
                                                    tone: 'border-emerald-500/45',
                                                },
                                            ].map((opt) => {
                                                const active = form.data.mode === opt.id;
                                                return (
                                                    <button
                                                        key={opt.id}
                                                        type="button"
                                                        onClick={() => form.setData('mode', opt.id)}
                                                        className={`rounded-xl border p-3.5 text-left transition-all ${
                                                            active
                                                                ? 'border-brand-600 bg-brand-600/8 ring-brand-600/20 ring-2'
                                                                : `${opt.tone} hover:bg-muted/40`
                                                        }`}
                                                    >
                                                        <div className="flex items-center justify-between gap-1">
                                                            <span className="text-xs font-bold">{opt.title}</span>
                                                            {active && <CheckCircle2 className="text-brand-600 size-4 shrink-0" />}
                                                        </div>
                                                        <p className="text-muted-foreground mt-1 text-[11px] leading-snug">{opt.desc}</p>
                                                    </button>
                                                );
                                            })}
                                        </div>
                                        {form.data.mode !== 'sandbox' && (
                                            <p className="flex items-center gap-1.5 text-xs text-emerald-700 dark:text-emerald-300">
                                                <Lock className="size-3.5" />
                                                Sandbox bypass is automatically locked (HTTP 403) while Stripe mode is active.
                                            </p>
                                        )}
                                    </div>

                                    {/* Publishable Key */}
                                    <div className="space-y-1.5">
                                        <Label htmlFor="stripe-pk">Stripe Publishable Key</Label>
                                        <Input
                                            id="stripe-pk"
                                            value={form.data.publishable_key}
                                            onChange={(e) => form.setData('publishable_key', e.target.value)}
                                            placeholder={form.data.mode === 'stripe_live' ? 'pk_live_51...' : 'pk_test_51...'}
                                            className="font-mono text-xs"
                                        />
                                        {form.errors.publishable_key && (
                                            <p className="text-xs text-rose-500">{form.errors.publishable_key}</p>
                                        )}
                                    </div>

                                    {/* Secret Key */}
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between gap-2">
                                            <Label htmlFor="stripe-sk">Stripe Secret Key (Encrypted at Rest)</Label>
                                            {stripe.has_secret_key && (
                                                <Badge variant="outline" className="font-mono text-[11px] text-emerald-600 dark:text-emerald-400">
                                                    Stored: {stripe.secret_key_masked}
                                                </Badge>
                                            )}
                                        </div>
                                        <Input
                                            id="stripe-sk"
                                            type="password"
                                            autoComplete="new-password"
                                            value={form.data.secret_key}
                                            onChange={(e) => form.setData('secret_key', e.target.value)}
                                            placeholder={
                                                stripe.has_secret_key
                                                    ? 'Leave blank to keep encrypted secret key unchanged'
                                                    : form.data.mode === 'stripe_live'
                                                      ? 'sk_live_51...'
                                                      : 'sk_test_51...'
                                            }
                                            className="font-mono text-xs"
                                        />
                                        {stripe.has_secret_key && (
                                            <label className="text-muted-foreground flex items-center gap-2 pt-1 text-xs">
                                                <Checkbox
                                                    checked={form.data.clear_secret_key}
                                                    onCheckedChange={(v) => form.setData('clear_secret_key', Boolean(v))}
                                                />
                                                Remove stored secret key from vault
                                            </label>
                                        )}
                                        {form.errors.secret_key && <p className="text-xs text-rose-500">{form.errors.secret_key}</p>}
                                    </div>

                                    {/* Webhook Signing Secret */}
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between gap-2">
                                            <Label htmlFor="stripe-whsec">Stripe Webhook Signing Secret (Encrypted)</Label>
                                            {stripe.has_webhook_secret && (
                                                <Badge variant="outline" className="font-mono text-[11px] text-emerald-600 dark:text-emerald-400">
                                                    Stored: {stripe.webhook_secret_masked}
                                                </Badge>
                                            )}
                                        </div>
                                        <Input
                                            id="stripe-whsec"
                                            type="password"
                                            autoComplete="new-password"
                                            value={form.data.webhook_secret}
                                            onChange={(e) => form.setData('webhook_secret', e.target.value)}
                                            placeholder={
                                                stripe.has_webhook_secret
                                                    ? 'Leave blank to keep encrypted webhook signing secret'
                                                    : 'whsec_...'
                                            }
                                            className="font-mono text-xs"
                                        />
                                        {stripe.has_webhook_secret && (
                                            <label className="text-muted-foreground flex items-center gap-2 pt-1 text-xs">
                                                <Checkbox
                                                    checked={form.data.clear_webhook_secret}
                                                    onCheckedChange={(v) => form.setData('clear_webhook_secret', Boolean(v))}
                                                />
                                                Remove stored webhook signing secret
                                            </label>
                                        )}
                                        {form.errors.webhook_secret && <p className="text-xs text-rose-500">{form.errors.webhook_secret}</p>}
                                    </div>

                                    {/* Statement Descriptor & Connect Country */}
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="statement-desc">Bank Statement Descriptor (max 22 chars)</Label>
                                            <Input
                                                id="statement-desc"
                                                maxLength={22}
                                                value={form.data.statement_descriptor}
                                                onChange={(e) => form.setData('statement_descriptor', e.target.value)}
                                                placeholder="MITLANCE"
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="connect-country">Default Connect Country (ISO-2)</Label>
                                            <Input
                                                id="connect-country"
                                                maxLength={2}
                                                value={form.data.connect_default_country}
                                                onChange={(e) => form.setData('connect_default_country', e.target.value.toUpperCase())}
                                                placeholder="US"
                                                className="font-mono uppercase"
                                            />
                                        </div>
                                    </div>

                                    {/* Stripe Connect Express Automated Payouts Toggle */}
                                    <label className="bg-muted/30 flex cursor-pointer items-start gap-3 rounded-xl border p-4">
                                        <Checkbox
                                            checked={form.data.connect_payouts_enabled}
                                            onCheckedChange={(v) => form.setData('connect_payouts_enabled', Boolean(v))}
                                            className="mt-0.5"
                                        />
                                        <div className="space-y-0.5">
                                            <span className="text-sm font-semibold">Enable Automated Stripe Connect Express Seller Payouts</span>
                                            <p className="text-muted-foreground text-xs leading-relaxed">
                                                Lets sellers connect their bank via official Stripe Express onboarding on{' '}
                                                <code className="font-mono">/seller/earnings</code>. When an admin approves a verified withdrawal,
                                                Mitlance automatically executes a real Stripe Transfer (<code className="font-mono">tr_...</code>).
                                            </p>
                                        </div>
                                    </label>

                                    <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={testingConnection || !stripe.has_secret_key}
                                            onClick={runConnectionTest}
                                        >
                                            <RefreshCw className={`size-4 ${testingConnection ? 'animate-spin' : ''}`} />
                                            {testingConnection ? 'Verifying with Stripe...' : 'Test Live Connection & Balance'}
                                        </Button>

                                        <Button
                                            type="submit"
                                            disabled={form.processing}
                                            className="bg-brand-600 hover:bg-brand-700 text-white"
                                        >
                                            <ShieldCheck className="size-4" />
                                            {form.processing ? 'Encrypting & Saving...' : 'Save & Encrypt Stripe Settings'}
                                        </Button>
                                    </div>
                                </form>

                                {/* Live Test Result Banner */}
                                {testResult && (
                                    <div
                                        className={`mt-5 rounded-xl border p-4 text-xs ${
                                            testResult.ok
                                                ? 'border-emerald-500/35 bg-emerald-500/8 text-emerald-900 dark:text-emerald-100'
                                                : 'border-rose-500/35 bg-rose-500/8 text-rose-900 dark:text-rose-100'
                                        }`}
                                    >
                                        {testResult.ok && testResult.account ? (
                                            <div className="space-y-2.5">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="inline-flex items-center gap-1.5 font-bold">
                                                        <CheckCircle2 className="size-4 text-emerald-500" />
                                                        Connected to {testResult.account.business_name} ({testResult.account.account_id})
                                                    </span>
                                                    <Badge className={testResult.account.livemode ? 'bg-emerald-600 text-white' : 'bg-indigo-600 text-white'}>
                                                        {testResult.account.livemode ? 'LIVE ACCOUNT' : 'TEST ACCOUNT'}
                                                    </Badge>
                                                </div>
                                                <div className="grid gap-2 sm:grid-cols-3">
                                                    <div className="bg-background/70 rounded-lg border p-2.5">
                                                        <p className="text-muted-foreground text-[11px]">Available USD Balance</p>
                                                        <p className="font-display text-sm font-bold">
                                                            {formatUsd(testResult.account.available_usd_cents)}
                                                        </p>
                                                    </div>
                                                    <div className="bg-background/70 rounded-lg border p-2.5">
                                                        <p className="text-muted-foreground text-[11px]">Pending USD Balance</p>
                                                        <p className="font-display text-sm font-bold">
                                                            {formatUsd(testResult.account.pending_usd_cents)}
                                                        </p>
                                                    </div>
                                                    <div className="bg-background/70 rounded-lg border p-2.5">
                                                        <p className="text-muted-foreground text-[11px]">Capabilities</p>
                                                        <p className="font-semibold">
                                                            Charges: {testResult.account.charges_enabled ? 'ON' : 'OFF'} · Payouts:{' '}
                                                            {testResult.account.payouts_enabled ? 'ON' : 'OFF'}
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        ) : (
                                            <p className="inline-flex items-center gap-2 font-semibold">
                                                <XCircle className="size-4 text-rose-500" />
                                                {testResult.message ?? 'Stripe connection check failed.'}
                                            </p>
                                        )}
                                    </div>
                                )}

                                {stripe.last_verified_at && !testResult && (
                                    <p className="text-muted-foreground mt-4 text-xs">
                                        Last verified account: <span className="font-mono font-semibold">{stripe.last_verified_account_id}</span> on{' '}
                                        {new Date(stripe.last_verified_at).toLocaleString()}
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    {/* Right: Webhook Setup & Zero-Loophole Security Guarantees */}
                    <div className="space-y-6 lg:col-span-5">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Webhook className="text-brand-500 size-4" />
                                    Stripe Webhook Endpoint Setup
                                </CardTitle>
                                <CardDescription>
                                    Add this endpoint in Stripe Dashboard → Developers → Webhooks and paste the generated{' '}
                                    <code className="font-mono">whsec_...</code> signing secret on the left.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="flex items-center gap-2">
                                    <Input readOnly value={webhookUrl} className="font-mono text-xs" />
                                    <Button type="button" variant="outline" size="sm" onClick={copyWebhookUrl}>
                                        <Copy className="size-3.5" />
                                        {copiedWebhook ? 'Copied' : 'Copy'}
                                    </Button>
                                </div>

                                <div className="space-y-2">
                                    <p className="text-xs font-semibold">Required Events to Subscribe</p>
                                    <div className="divide-y rounded-lg border text-xs">
                                        {requiredWebhookEvents.map((ev) => (
                                            <div key={ev.name} className="p-2.5">
                                                <p className="font-mono font-semibold text-indigo-600 dark:text-indigo-400">{ev.name}</p>
                                                <p className="text-muted-foreground mt-0.5 text-[11px]">{ev.purpose}</p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <ShieldCheck className="size-4 text-emerald-500" />
                                    Zero-Loophole Security Architecture
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2.5 text-xs">
                                {[
                                    'Pending-First Checkout: Zero Bidcoins, Connects, or Order Escrow credited before Stripe confirms payment_status=paid.',
                                    'Dual-Verified Fulfillment: Signed Webhook + Server-to-Server Return Check share row-locked (lockForUpdate) idempotent fulfillment.',
                                    'Tamper-Proof Amount & Currency Match: Verified amount_total & currency must exactly match server-stored payment minor units.',
                                    'Replay Attack Protection: Every Stripe event_id is atomically deduplicated in stripe_webhook_events with 300s timestamp window.',
                                    'Sandbox Lockout: When Stripe Test or Live mode is active, all sandbox checkout/confirmation routes hard-return HTTP 403.',
                                    'Strict Super Admin Vault: Secret keys are encrypted at rest (AES-256) and strictly restricted to Super Admin (settings.manage).',
                                ].map((item) => (
                                    <div key={item} className="flex items-start gap-2">
                                        <CheckCircle2 className="mt-0.5 size-3.5 shrink-0 text-emerald-500" />
                                        <span className="text-muted-foreground leading-relaxed">{item}</span>
                                    </div>
                                ))}

                                {!stripe.has_webhook_secret && stripe.is_stripe_active && (
                                    <div className="mt-3 flex items-start gap-2 rounded-lg border border-amber-500/35 bg-amber-500/10 p-3 text-amber-800 dark:text-amber-200">
                                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                        <span>
                                            Webhook Signing Secret is not saved yet. Add your <code className="font-mono">whsec_...</code> key so
                                            asynchronous Stripe webhooks can be verified.
                                        </span>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>

                {/* Live Payment & Webhook Audit Logs */}
                <Card>
                    <CardHeader className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <CreditCard className="text-brand-500 size-5" />
                                Live Stripe Payments &amp; Webhook Telemetry
                            </CardTitle>
                            <CardDescription>Real-time audit trail of Stripe Checkout sessions and incoming signed webhooks.</CardDescription>
                        </div>
                        <div className="flex gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant={activeLogTab === 'payments' ? 'default' : 'outline'}
                                onClick={() => setActiveLogTab('payments')}
                            >
                                Stripe Payments ({recentPayments.length})
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant={activeLogTab === 'webhooks' ? 'default' : 'outline'}
                                onClick={() => setActiveLogTab('webhooks')}
                            >
                                Webhook Events ({recentWebhooks.length})
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {activeLogTab === 'payments' ? (
                            recentPayments.length > 0 ? (
                                <div className="divide-y rounded-lg border text-xs">
                                    {recentPayments.map((p) => (
                                        <div key={p.id} className="flex flex-col justify-between gap-2 p-3.5 sm:flex-row sm:items-center">
                                            <div className="space-y-0.5">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-mono font-bold">PAY-{p.id}</span>
                                                    <Badge variant="outline" className="uppercase">
                                                        {p.purpose}
                                                    </Badge>
                                                    <Badge variant="outline" className={PAYMENT_STATUS_BADGE[p.status] ?? ''}>
                                                        {p.status_label}
                                                    </Badge>
                                                    {p.order_number && <span className="font-mono text-muted-foreground">{p.order_number}</span>}
                                                </div>
                                                <p className="text-muted-foreground">
                                                    {p.buyer_name} ({p.buyer_email})
                                                </p>
                                                <p className="text-muted-foreground font-mono text-[11px]">
                                                    {p.provider_payment_id ? `PI: ${p.provider_payment_id}` : ''}
                                                    {p.provider_session_id ? ` · Session: ${p.provider_session_id}` : ''}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <p className="font-display text-sm font-extrabold">{formatUsd(p.amount_cents)}</p>
                                                <p className="text-muted-foreground text-[11px]">
                                                    {p.paid_at
                                                        ? `Verified ${new Date(p.paid_at).toLocaleString()}`
                                                        : p.created_at
                                                          ? new Date(p.created_at).toLocaleString()
                                                          : ''}
                                                </p>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-muted-foreground py-8 text-center text-sm">
                                    No Stripe Checkout payments recorded yet. Switch to Stripe Test or Live Mode above to begin processing real
                                    payments.
                                </p>
                            )
                        ) : recentWebhooks.length > 0 ? (
                            <div className="divide-y rounded-lg border text-xs">
                                {recentWebhooks.map((ev) => (
                                    <div key={ev.id} className="flex flex-col justify-between gap-2 p-3.5 sm:flex-row sm:items-center">
                                        <div className="space-y-0.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-mono font-bold text-indigo-600 dark:text-indigo-400">{ev.event_type}</span>
                                                <Badge variant="outline" className={WEBHOOK_STATUS_BADGE[ev.status] ?? ''}>
                                                    {ev.status}
                                                </Badge>
                                                <span className="text-muted-foreground font-mono text-[11px]">{ev.event_id}</span>
                                            </div>
                                            {ev.summary && <p className="text-muted-foreground">{ev.summary}</p>}
                                            {ev.error_message && <p className="text-rose-500">{ev.error_message}</p>}
                                        </div>
                                        <p className="text-muted-foreground shrink-0 text-[11px]">
                                            {ev.processed_at ? new Date(ev.processed_at).toLocaleString() : ''}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-muted-foreground py-8 text-center text-sm">No Stripe webhook deliveries logged yet.</p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
