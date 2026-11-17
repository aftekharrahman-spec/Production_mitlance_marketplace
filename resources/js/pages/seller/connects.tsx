import { PaginationBar } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { formatMoneyCents, type PaginationMeta } from '@/types/job';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, CheckCircle2, FileSearch, Sparkles } from 'lucide-react';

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

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Connects Wallet', href: '/seller/connects' }];

export default function SellerConnects({
    connectsBalance,
    bundles,
    transactions,
    pagination,
}: {
    connectsBalance: number;
    bundles: ConnectsBundle[];
    transactions: ConnectsTx[];
    pagination: PaginationMeta;
}) {
    const buyBundle = (bundleKey: string) => {
        router.post(route('seller.connects.purchase'), { bundle_key: bundleKey });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Connects Balance & Packs" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Connects Wallet</h1>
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
                        <p className="text-muted-foreground max-w-md text-xs leading-relaxed">
                            Jobs typically require 2, 4, or 6 Connects depending on project budget tier. Every bundle purchase creates an immutable
                            platform ledger entry.
                        </p>
                    </CardContent>
                </Card>

                {/* Packs */}
                <div className="grid gap-4 md:grid-cols-3">
                    {bundles.map((bundle) => (
                        <Card key={bundle.key} className={bundle.badge ? 'border-brand-500/40' : ''}>
                            <CardHeader>
                                <div className="flex items-center justify-between gap-2">
                                    <CardTitle className="text-lg">{bundle.label}</CardTitle>
                                    {bundle.badge && <Badge className="bg-brand-600 text-white">{bundle.badge}</Badge>}
                                </div>
                                <CardDescription>{bundle.connects} Connects added instantly</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="font-display text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                    {formatMoneyCents(bundle.price_cents)}
                                </p>
                                <Button
                                    type="button"
                                    onClick={() => buyBundle(bundle.key)}
                                    className="bg-brand-600 hover:bg-brand-700 w-full text-white"
                                >
                                    <CheckCircle2 className="size-4" />
                                    Purchase Pack
                                </Button>
                            </CardContent>
                        </Card>
                    ))}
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
