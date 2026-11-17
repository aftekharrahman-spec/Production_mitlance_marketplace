import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, BadgeDollarSign, ChevronLeft, ChevronRight, Lock, RotateCcw, Wallet } from 'lucide-react';

interface LedgerRow {
    id: number;
    transaction_group: string;
    wallet_label: string;
    owner_type: string;
    direction: 'debit' | 'credit';
    bucket: string;
    entry_type: string;
    entry_label: string;
    amount_cents: number;
    currency: string;
    order_id: number | null;
    order_number: string | null;
    description: string;
    available_at: string | null;
    created_at: string | null;
}

interface RecentOrderRow {
    id: number;
    order_number: string;
    gig_title: string;
    buyer_name: string;
    seller_name: string;
    status: string;
    status_label: string;
    total_cents: number;
    buyer_fee_cents: number;
    seller_commission_cents: number;
    seller_net_cents: number;
    created_at: string | null;
}

interface Props {
    summary: {
        escrow_held_cents: number;
        revenue_cents: number;
        gross_volume_cents: number;
        refunded_cents: number;
    };
    entries: LedgerRow[];
    pagination: {
        current_page: number;
        last_page: number;
        total: number;
        prev_url: string | null;
        next_url: string | null;
    };
    recentOrders: RecentOrderRow[];
}

function money(cents: number): string {
    return `$${(cents / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function AdminTransactions({ summary, entries, pagination, recentOrders }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Admin Console', href: route('admin.dashboard') },
                { title: 'Transactions & Escrow Ledger', href: route('admin.transactions.index') },
            ]}
            panel="admin"
        >
            <Head title="Transactions & Escrow Ledger" />

            <div className="space-y-6 p-6">
                <div>
                    <h1 className="font-display text-2xl font-bold tracking-tight">Transactions &amp; Escrow Ledger</h1>
                    <p className="text-muted-foreground text-sm">
                        Real-time balances derived strictly from Hirely&apos;s immutable double-entry accounting ledger.
                    </p>
                </div>

                {/* KPIs */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="flex items-center justify-between p-5">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium">Escrow Held</p>
                                <p className="font-display mt-1 text-2xl font-extrabold">{money(summary.escrow_held_cents)}</p>
                            </div>
                            <Lock className="text-brand-500 size-7" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center justify-between p-5">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium">Platform Revenue</p>
                                <p className="font-display mt-1 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                    {money(summary.revenue_cents)}
                                </p>
                            </div>
                            <BadgeDollarSign className="size-7 text-emerald-500" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center justify-between p-5">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium">Gross Volume</p>
                                <p className="font-display mt-1 text-2xl font-extrabold">{money(summary.gross_volume_cents)}</p>
                            </div>
                            <Wallet className="text-muted-foreground size-7" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center justify-between p-5">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium">Escrow Refunded</p>
                                <p className="font-display mt-1 text-2xl font-extrabold">{money(summary.refunded_cents)}</p>
                            </div>
                            <RotateCcw className="size-7 text-rose-500" />
                        </CardContent>
                    </Card>
                </div>

                {/* Recent Orders Snapshot */}
                <Card>
                    <CardHeader>
                        <CardTitle className="font-display text-lg">Recent Marketplace Orders</CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        {recentOrders.length > 0 ? (
                            <table className="w-full text-left text-xs">
                                <thead className="text-muted-foreground border-b">
                                    <tr>
                                        <th className="py-2 pr-4 font-semibold">Order</th>
                                        <th className="py-2 pr-4 font-semibold">Buyer → Seller</th>
                                        <th className="py-2 pr-4 font-semibold">Status</th>
                                        <th className="py-2 pr-4 text-right font-semibold">Total</th>
                                        <th className="py-2 pr-4 text-right font-semibold">Platform Fees</th>
                                        <th className="py-2 text-right font-semibold">Seller Net</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {recentOrders.map((ord) => (
                                        <tr key={ord.id}>
                                            <td className="py-2.5 pr-4 font-mono font-semibold">{ord.order_number}</td>
                                            <td className="py-2.5 pr-4">
                                                {ord.buyer_name} → {ord.seller_name}
                                            </td>
                                            <td className="py-2.5 pr-4">
                                                <Badge variant="outline">{ord.status_label}</Badge>
                                            </td>
                                            <td className="py-2.5 pr-4 text-right font-semibold">{money(ord.total_cents)}</td>
                                            <td className="py-2.5 pr-4 text-right text-emerald-600 dark:text-emerald-400">
                                                {money(ord.buyer_fee_cents + ord.seller_commission_cents)}
                                            </td>
                                            <td className="py-2.5 text-right">{money(ord.seller_net_cents)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        ) : (
                            <p className="text-muted-foreground py-6 text-center text-sm">No marketplace orders recorded yet.</p>
                        )}
                    </CardContent>
                </Card>

                {/* Immutable Double-Entry Ledger */}
                <Card>
                    <CardHeader>
                        <CardTitle className="font-display text-lg">Double-Entry Ledger ({pagination.total} rows)</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4 overflow-x-auto">
                        {entries.length > 0 ? (
                            <table className="w-full text-left text-xs">
                                <thead className="text-muted-foreground border-b">
                                    <tr>
                                        <th className="py-2 pr-4 font-semibold">Group UUID</th>
                                        <th className="py-2 pr-4 font-semibold">Account / Bucket</th>
                                        <th className="py-2 pr-4 font-semibold">Entry Type</th>
                                        <th className="py-2 pr-4 font-semibold">Order</th>
                                        <th className="py-2 pr-4 font-semibold">Direction</th>
                                        <th className="py-2 text-right font-semibold">Amount</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {entries.map((row) => (
                                        <tr key={row.id}>
                                            <td className="text-muted-foreground py-2.5 pr-4 font-mono">{row.transaction_group.slice(0, 8)}</td>
                                            <td className="py-2.5 pr-4">
                                                <p className="font-semibold">{row.wallet_label}</p>
                                                <p className="text-muted-foreground text-[11px]">{row.bucket}</p>
                                            </td>
                                            <td className="py-2.5 pr-4">
                                                <p>{row.entry_label}</p>
                                                <p className="text-muted-foreground text-[11px]">{row.description}</p>
                                            </td>
                                            <td className="py-2.5 pr-4 font-mono">{row.order_number ?? '—'}</td>
                                            <td className="py-2.5 pr-4">
                                                <span
                                                    className={cn(
                                                        'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase',
                                                        row.direction === 'credit'
                                                            ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                            : 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
                                                    )}
                                                >
                                                    {row.direction === 'credit' ? (
                                                        <ArrowDownLeft className="size-3" />
                                                    ) : (
                                                        <ArrowUpRight className="size-3" />
                                                    )}
                                                    {row.direction}
                                                </span>
                                            </td>
                                            <td className="py-2.5 text-right font-mono font-bold">{money(row.amount_cents)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        ) : (
                            <p className="text-muted-foreground py-6 text-center text-sm">No ledger transactions yet.</p>
                        )}

                        {pagination.last_page > 1 && (
                            <div className="flex items-center justify-between border-t pt-4">
                                <span className="text-muted-foreground text-xs">
                                    Page {pagination.current_page} of {pagination.last_page}
                                </span>
                                <div className="flex items-center gap-2">
                                    <Button variant="outline" size="sm" disabled={!pagination.prev_url} asChild={Boolean(pagination.prev_url)}>
                                        {pagination.prev_url ? (
                                            <Link href={pagination.prev_url}>
                                                <ChevronLeft className="size-4" /> Previous
                                            </Link>
                                        ) : (
                                            <span>
                                                <ChevronLeft className="size-4" /> Previous
                                            </span>
                                        )}
                                    </Button>
                                    <Button variant="outline" size="sm" disabled={!pagination.next_url} asChild={Boolean(pagination.next_url)}>
                                        {pagination.next_url ? (
                                            <Link href={pagination.next_url}>
                                                Next <ChevronRight className="size-4" />
                                            </Link>
                                        ) : (
                                            <span>
                                                Next <ChevronRight className="size-4" />
                                            </span>
                                        )}
                                    </Button>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
