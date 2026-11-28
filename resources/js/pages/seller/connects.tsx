import { PaginationBar } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { formatMoneyCents, type PaginationMeta } from '@/types/job';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, CheckCircle2, ExternalLink, FileSearch, Lock, ShieldCheck, Sparkles } from 'lucide-react';
import { useState } from 'react';

interface ConnectsBundle {
    key: string;
    connects: number;
    price_cents: number;
    label: string;
    badge: string | null;
}

interface ConnectsTx {
    id: number;
    delta: number;
    balance_after: number;
    type: string;
    description: string;
    created_at: string | null;
}

interface PaymentGatewayState {
    mode: string;
    is_stripe_active: boolean;
    is_live_mode: boolean;
    is_sandbox_allowed: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Connects Wallet', href: '/seller/connects' }];

export default function SellerConnects({
    connectsBalance,
    bundles,
    transactions,
    pagination,
    paymentGateway,
}: {
    connectsBalance: number;
    bundles: ConnectsBundle[];
    transactions: ConnectsTx[];
    pagination: PaginationMeta;
    paymentGateway?: PaymentGatewayState;
}) {
    const [buyingKey, setBuyingKey] = useState<string | null>(null);
    const isStripeActive = paymentGateway?.is_stripe_active ?? false;
    const isLiveMode = paymentGateway?.is_live_mode ?? false;

    const buyBundle = (bundleKey: string) => {
        if (buyingKey !== null) return;
        setBuyingKey(bundleKey);
        router.post(
            route('seller.connects.purchase'),
            { bundle_key: bundleKey },
            { onFinish: () => setBuyingKey(null) },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Connects Balance & Packs" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Connects Wallet</h1>
                            {isStripeActive ? (
                                <Badge className="gap-1 bg-indigo-600 text-white">
                                    <Lock className="size-3" />
                                    {isLiveMode ? 'Stripe Verified Checkout' : 'Stripe Test Checkout'}
                                </Badge>
                            ) : (
                                <Badge variant="secondary">Sandbox Mode</Badge>
                            )}
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Use Connects to bid on fixed-price and hourly client briefs. Closed-job bids are refunded automatically.
                        </p>
                    </div>

                    <Button asChild variant="outline">
                        <Link href={route('jobs.index')}>
                            <FileSearch className="size-4" />
                            Browse Jobs
                        </Link>
                    </Button>
                </div>

                {/* Balance Banner */}
                <Card className="border-brand-500/30 bg-brand-500/5">
                    <CardContent className="flex flex-col justify-between gap-4 p-6 sm:flex-row sm:items-center">
                        <div className="space-y-1">
                            <p className="text-muted-foreground text-xs font-semibold tracking-wider uppercase">Available Balance</p>
                            <p className="font-display flex items-center gap-2 text-3xl font-extrabold">
                                <Sparkles className="text-brand-500 size-6" />
                                {connectsBalance} Connects
                            </p>
                        </div>
                        <div className="max-w-md space-y-1.5 text-xs leading-relaxed">
                            <p className="text-muted-foreground">
                                Jobs typically require 2, 4, or 6 Connects depending on project budget tier. Every bundle purchase creates an
                                immutable platform ledger entry.
                            </p>
                            {isStripeActive && (
                                <p className="inline-flex items-center gap-1.5 font-medium text-emerald-700 dark:text-emerald-300">
                                    <ShieldCheck className="size-3.5 shrink-0" />
                                    Official Stripe Checkout verifies payment before crediting Connects.
                                </p>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Packs */}
                <div className="grid gap-4 md:grid-cols-3">
                    {bundles.map((bundle) => {
                        const loading = buyingKey === bundle.key;
                        return (
                            <Card key={bundle.key} className={bundle.badge ? 'border-brand-500/40' : ''}>
                                <CardHeader>
                                    <div className="flex items-center justify-between gap-2">
                                        <CardTitle className="text-lg">{bundle.label}</CardTitle>
                                        {bundle.badge && <Badge className="bg-brand-600 text-white">{bundle.badge}</Badge>}
                                    </div>
                                    <CardDescription>
                                        {isStripeActive
                                            ? `${bundle.connects} Connects credited upon Stripe verification`
                                            : `${bundle.connects} Connects added instantly`}
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <p className="font-display text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                        {formatMoneyCents(bundle.price_cents)}
                                    </p>
                                    <Button
                                        type="button"
                                        disabled={buyingKey !== null}
                                        onClick={() => buyBundle(bundle.key)}
                                        className="bg-brand-600 hover:bg-brand-700 w-full text-white"
                                    >
                                        {isStripeActive ? (
                                            <>
                                                <ExternalLink className="size-4" />
                                                {loading
                                                    ? 'Opening Stripe Checkout...'
                                                    : `Pay ${formatMoneyCents(bundle.price_cents)} via Stripe`}
                                            </>
                                        ) : (
                                            <>
                                                <CheckCircle2 className="size-4" />
                                                {loading ? 'Processing...' : 'Purchase Pack'}
                                            </>
                                        )}
                                    </Button>
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>

                {/* Transaction History */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">Connects History</CardTitle>
                        <CardDescription>Auditable credits, proposal debits, and automatic closed-job refunds.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {transactions.length > 0 ? (
                            <div className="divide-y rounded-lg border">
                                {transactions.map((tx) => {
                                    const positive = tx.delta >= 0;
                                    return (
                                        <div key={tx.id} className="flex items-center justify-between gap-4 px-4 py-3 text-sm">
                                            <div className="flex items-center gap-3">
                                                <div
                                                    className={`flex size-8 items-center justify-center rounded-full ${
                                                        positive
                                                            ? 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-400'
                                                            : 'bg-rose-500/12 text-rose-600 dark:text-rose-400'
                                                    }`}
                                                >
                                                    {positive ? <ArrowDownLeft className="size-4" /> : <ArrowUpRight className="size-4" />}
                                                </div>
                                                <div>
                                                    <p className="font-medium">{tx.description}</p>
                                                    <p className="text-muted-foreground text-xs">{tx.type.replaceAll('_', ' ')}</p>
                                                </div>
                                            </div>
                                            <div className="text-right">
                                                <p
                                                    className={`font-display font-bold ${
                                                        positive ? 'text-emerald-600 dark:text-emerald-400' : 'text-foreground'
                                                    }`}
                                                >
                                                    {positive ? `+${tx.delta}` : tx.delta}
                                                </p>
                                                <p className="text-muted-foreground text-xs">Bal: {tx.balance_after}</p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <p className="text-muted-foreground py-6 text-center text-sm">No Connects activity recorded yet.</p>
                        )}

                        <PaginationBar pagination={pagination} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
