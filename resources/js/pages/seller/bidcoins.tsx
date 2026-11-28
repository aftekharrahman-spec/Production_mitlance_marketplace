import { PaginationBar } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type BidcoinPack, type BidcoinTransactionItem, type ContestPagination } from '@/types/contest';
import { formatMoneyCents } from '@/types/job';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, CheckCircle2, Coins, CreditCard, ExternalLink, Lock, ShieldCheck, Sparkles, Trophy } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Bidcoin Wallet', href: '/seller/bidcoins' }];

interface PaymentGatewayState {
    mode: string;
    is_stripe_active: boolean;
    is_live_mode: boolean;
    is_sandbox_allowed: boolean;
}

interface Props {
    bidcoinBalance: number;
    packs: BidcoinPack[];
    transactions: BidcoinTransactionItem[];
    pagination: ContestPagination;
    paymentGateway?: PaymentGatewayState;
    pendingCheckouts?: number;
}

export default function SellerBidcoinsPage({
    bidcoinBalance,
    packs,
    transactions,
    pagination,
    paymentGateway,
    pendingCheckouts = 0,
}: Props) {
    const [buyingPackKey, setBuyingPackKey] = useState<string | null>(null);
    const isStripeActive = paymentGateway?.is_stripe_active ?? false;
    const isLiveMode = paymentGateway?.is_live_mode ?? false;

    const buyPack = (packKey: string) => {
        if (buyingPackKey !== null) return;
        setBuyingPackKey(packKey);
        router.post(
            route('seller.bidcoins.purchase'),
            { pack_key: packKey },
            {
                onFinish: () => setBuyingPackKey(null),
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Bidcoin Wallet & Packs" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Bidcoin Wallet &amp; Store</h1>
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
                            Purchase Bidcoins to compete in buyer-launched Project Contests and boost your application to #1 Top Bid.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button asChild variant="outline">
                            <Link href={route('seller.contests.index')}>My Contest Bids</Link>
                        </Button>
                        <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                            <Link href={route('contests.index')}>
                                <Trophy className="size-4" />
                                Browse Contests
                            </Link>
                        </Button>
                    </div>
                </div>

                {/* Balance Banner */}
                <Card className="border-amber-500/35 bg-amber-500/5">
                    <CardContent className="flex flex-col justify-between gap-4 p-6 sm:flex-row sm:items-center">
                        <div className="space-y-1">
                            <p className="text-muted-foreground text-xs font-semibold tracking-wider uppercase">Available Bidcoins</p>
                            <p className="font-display flex items-center gap-2 text-3xl font-extrabold text-amber-600 dark:text-amber-400">
                                <Coins className="size-7" />
                                {bidcoinBalance} Bidcoins
                            </p>
                            {pendingCheckouts > 0 && (
                                <p className="text-xs font-medium text-amber-700 dark:text-amber-300">
                                    {pendingCheckouts} Stripe Checkout session(s) awaiting payment confirmation.
                                </p>
                            )}
                        </div>
                        <div className="max-w-md space-y-1.5 text-xs leading-relaxed">
                            <p className="text-muted-foreground">
                                Stake higher Bidcoins on active contests to earn the Top Bid crown and increase your Top Application score. Cancelled
                                contests automatically refund your staked Bidcoins.
                            </p>
                            {isStripeActive && (
                                <p className="inline-flex items-center gap-1.5 font-medium text-emerald-700 dark:text-emerald-300">
                                    <ShieldCheck className="size-3.5 shrink-0" />
                                    Payments open Stripe’s official hosted checkout page. Bidcoins are credited automatically after Stripe verifies
                                    payment.
                                </p>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Purchasable Packs */}
                <div className="grid gap-4 md:grid-cols-3">
                    {packs.map((pack) => {
                        const total = pack.total_bidcoins ?? pack.bidcoins + pack.bonus_bidcoins;
                        const loading = buyingPackKey === pack.key;
                        return (
                            <Card key={pack.key} className={pack.badge ? 'border-amber-500/45' : ''}>
                                <CardHeader>
                                    <div className="flex items-center justify-between gap-2">
                                        <CardTitle className="text-lg">{pack.label}</CardTitle>
                                        {pack.badge && <Badge className="bg-amber-500 text-white">{pack.badge}</Badge>}
                                    </div>
                                    <CardDescription>
                                        {pack.bidcoins} Bidcoins
                                        {pack.bonus_bidcoins > 0 && (
                                            <span className="ml-1 font-semibold text-emerald-600 dark:text-emerald-400">
                                                + {pack.bonus_bidcoins} Bonus = {total} BC
                                            </span>
                                        )}
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="flex items-baseline justify-between">
                                        <p className="font-display text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                            {formatMoneyCents(pack.price_cents)}
                                        </p>
                                        <span className="text-muted-foreground inline-flex items-center gap-1 text-xs">
                                            {isStripeActive ? (
                                                <>
                                                    <CreditCard className="size-3.5 text-indigo-500" />
                                                    Stripe Verified + Invoice
                                                </>
                                            ) : (
                                                <>
                                                    <Sparkles className="size-3.5 text-amber-500" />
                                                    Sandbox credit + invoice
                                                </>
                                            )}
                                        </span>
                                    </div>
                                    <Button
                                        type="button"
                                        disabled={buyingPackKey !== null}
                                        onClick={() => buyPack(pack.key)}
                                        className="bg-brand-600 hover:bg-brand-700 w-full text-white"
                                    >
                                        {isStripeActive ? (
                                            <>
                                                <ExternalLink className="size-4" />
                                                {loading
                                                    ? 'Opening Stripe Checkout...'
                                                    : `Pay ${formatMoneyCents(pack.price_cents)} via Stripe`}
                                            </>
                                        ) : (
                                            <>
                                                <CheckCircle2 className="size-4" />
                                                {loading ? 'Processing...' : `Buy ${total} Bidcoins`}
                                            </>
                                        )}
                                    </Button>
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>

                {/* Bidcoin Ledger */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">Bidcoin Transaction Ledger</CardTitle>
                        <CardDescription>Immutable audit history of pack purchases, contest bids, boosts, and automatic refunds.</CardDescription>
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
                                                            : 'bg-amber-500/12 text-amber-600 dark:text-amber-400'
                                                    }`}
                                                >
                                                    {positive ? <ArrowDownLeft className="size-4" /> : <ArrowUpRight className="size-4" />}
                                                </div>
                                                <div>
                                                    <p className="font-medium">{tx.description}</p>
                                                    <p className="text-muted-foreground text-xs">
                                                        {tx.type.replaceAll('_', ' ')}
                                                        {tx.created_at ? ` · ${new Date(tx.created_at).toLocaleString()}` : ''}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="text-right">
                                                <p className={`font-display font-bold ${positive ? 'text-emerald-600 dark:text-emerald-400' : ''}`}>
                                                    {positive ? `+${tx.delta}` : tx.delta} BC
                                                </p>
                                                <p className="text-muted-foreground text-xs">Bal: {tx.balance_after} BC</p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <p className="text-muted-foreground py-8 text-center text-sm">No Bidcoin activity recorded yet.</p>
                        )}
                        <PaginationBar pagination={pagination} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
