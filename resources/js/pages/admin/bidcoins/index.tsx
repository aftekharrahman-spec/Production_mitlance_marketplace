import InputError from '@/components/input-error';
import { PaginationBar } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import {
    type BidcoinPack,
    type BidcoinTransactionItem,
    type ContestPagination,
    type ContestRulesConfig,
} from '@/types/contest';
import { formatMoneyCents } from '@/types/job';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, Coins, Lock, Save, Search, ShieldCheck, Trophy } from 'lucide-react';
import { useState } from 'react';

interface MemberOption {
    id: number;
    name: string;
    username: string | null;
    email: string;
    bidcoin_balance: number;
}

interface Props {
    canManageBidcoins: boolean;
    economy: {
        total_purchased_bidcoins: number;
        total_spent_bidcoins: number;
        total_refunded_bidcoins: number;
        total_admin_granted_bidcoins: number;
        circulating_bidcoins: number;
        pack_revenue_cents: number;
    };
    rules: ContestRulesConfig;
    packs: BidcoinPack[];
    members: MemberOption[];
    filters: {
        q: string;
        type: string;
    };
    transactions: BidcoinTransactionItem[];
    pagination: ContestPagination;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin', href: '/admin' },
    { title: 'Bidcoin Economy', href: '/admin/bidcoins' },
];

export default function AdminBidcoinEconomy({
    canManageBidcoins,
    economy,
    rules,
    packs,
    members,
    filters,
    transactions,
    pagination,
}: Props) {
    const [q, setQ] = useState(filters.q);

    const adjustForm = useForm({
        user_id: members[0] ? String(members[0].id) : '',
        direction: 'grant',
        amount: '50',
        reason: '',
    });

    const rulesForm = useForm({
        contests_enabled: rules.contests_enabled,
        default_min_bidcoins: String(rules.default_min_bidcoins),
        min_prize_dollars: String(Math.round(rules.min_prize_cents / 100)),
        max_prize_dollars: String(Math.round(rules.max_prize_cents / 100)),
        default_duration_days: String(rules.default_duration_days),
        max_duration_days: String(rules.max_duration_days),
        contest_commission_percent: String(rules.contest_commission_percent),
        refund_bidcoins_on_cancel: rules.refund_bidcoins_on_cancel,
        refund_percent_on_withdraw: String(rules.refund_percent_on_withdraw),
        welcome_bidcoins_grant: String(rules.welcome_bidcoins_grant),
    });

    const packsForm = useForm({
        packs: packs.map((p) => ({
            key: p.key,
            label: p.label,
            bidcoins: String(p.bidcoins),
            bonus_bidcoins: String(p.bonus_bidcoins),
            price_dollars: String((p.price_cents / 100).toFixed(2)),
            badge: p.badge ?? '',
        })),
    });

    const applyFilter = (patch: Partial<Props['filters']>) => {
        router.get(
            route('admin.bidcoins.index'),
            { q: patch.q ?? q, type: patch.type ?? filters.type },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Bidcoin Economy & Super Admin Governance" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Bidcoin Economy &amp; Ledger</h1>
                            {canManageBidcoins ? (
                                <Badge className="bg-indigo-600 text-white">
                                    <ShieldCheck className="mr-1 size-3.5" />
                                    Super Admin Control
                                </Badge>
                            ) : (
                                <Badge variant="outline">
                                    <Lock className="mr-1 size-3" />
                                    Read-Only Audit
                                </Badge>
                            )}
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Monitor global Bidcoin revenue, circulating supply, manual grants/deductions, pack pricing, and full transaction audit logs.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('admin.contests.index')}>
                            <Trophy className="size-4" />
                            Manage Contests
                        </Link>
                    </Button>
                </div>

                {/* Economy KPI Cards */}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Pack Revenue</p>
                            <p className="font-display mt-1 text-xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                {formatMoneyCents(economy.pack_revenue_cents)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Circulating</p>
                            <p className="font-display mt-1 text-xl font-bold text-amber-600 dark:text-amber-400">
                                {economy.circulating_bidcoins} BC
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Purchased</p>
                            <p className="font-display mt-1 text-xl font-bold">{economy.total_purchased_bidcoins} BC</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Spent on Bids</p>
                            <p className="font-display mt-1 text-xl font-bold">{economy.total_spent_bidcoins} BC</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Refunded</p>
                            <p className="font-display mt-1 text-xl font-bold">{economy.total_refunded_bidcoins} BC</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Grants</p>
                            <p className="font-display mt-1 text-xl font-bold">{economy.total_admin_granted_bidcoins} BC</p>
                        </CardContent>
                    </Card>
                </div>

                {/* Super Admin Exclusive Governance Controls */}
                {canManageBidcoins && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        {/* Manual Grant / Deduct */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">Manual Bidcoin Grant / Deduct</CardTitle>
                                <CardDescription>Super Admin adjustment with mandatory audit reason recorded in the Audit Log.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        adjustForm.post(route('admin.bidcoins.adjust'), {
                                            preserveScroll: true,
                                            onSuccess: () => adjustForm.setData('reason', ''),
                                        });
                                    }}
                                    className="space-y-4"
                                >
                                    <div className="space-y-1.5">
                                        <Label htmlFor="adj_user">Target Member</Label>
                                        <select
                                            id="adj_user"
                                            className="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
                                            value={adjustForm.data.user_id}
                                            onChange={(e) => adjustForm.setData('user_id', e.target.value)}
                                        >
                                            {members.map((m) => (
                                                <option key={m.id} value={m.id}>
                                                    {m.name} (@{m.username ?? m.email}) — {m.bidcoin_balance} BC
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={adjustForm.errors.user_id} />
                                    </div>

                                    <div className="grid grid-cols-2 gap-3">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="adj_dir">Action</Label>
                                            <select
                                                id="adj_dir"
                                                className="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
                                                value={adjustForm.data.direction}
                                                onChange={(e) => adjustForm.setData('direction', e.target.value)}
                                            >
                                                <option value="grant">Grant (+ Bidcoins)</option>
                                                <option value="deduct">Deduct (- Bidcoins)</option>
                                            </select>
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="adj_amt">Amount (Bidcoins)</Label>
                                            <Input
                                                id="adj_amt"
                                                type="number"
                                                min={1}
                                                value={adjustForm.data.amount}
                                                onChange={(e) => adjustForm.setData('amount', e.target.value)}
                                                required
                                            />
                                            <InputError message={adjustForm.errors.amount} />
                                        </div>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="adj_reason">Audit Reason</Label>
                                        <Input
                                            id="adj_reason"
                                            placeholder="e.g. Promotional Top-Rated bonus or dispute adjustment"
                                            value={adjustForm.data.reason}
                                            onChange={(e) => adjustForm.setData('reason', e.target.value)}
                                            required
                                        />
                                        <InputError message={adjustForm.errors.reason} />
                                    </div>

                                    <Button type="submit" disabled={adjustForm.processing} className="bg-brand-600 hover:bg-brand-700 w-full text-white">
                                        <Coins className="size-4" />
                                        Apply Bidcoin Adjustment
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        {/* Contest & Bidcoin Governance Rules */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">Contest &amp; Bidcoin Governance Rules</CardTitle>
                                <CardDescription>Control prize floors, commission %, and automatic refund policies platform-wide.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        rulesForm.put(route('admin.bidcoins.rules.update'), { preserveScroll: true });
                                    }}
                                    className="space-y-3"
                                >
                                    <div className="grid grid-cols-2 gap-3">
                                        <div className="space-y-1">
                                            <Label className="text-xs">Default Min Bidcoins</Label>
                                            <Input
                                                type="number"
                                                min={1}
                                                value={rulesForm.data.default_min_bidcoins}
                                                onChange={(e) => rulesForm.setData('default_min_bidcoins', e.target.value)}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Commission (%)</Label>
                                            <Input
                                                type="number"
                                                step="0.5"
                                                min={0}
                                                max={40}
                                                value={rulesForm.data.contest_commission_percent}
                                                onChange={(e) => rulesForm.setData('contest_commission_percent', e.target.value)}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Min Prize (USD)</Label>
                                            <Input
                                                type="number"
                                                min={5}
                                                value={rulesForm.data.min_prize_dollars}
                                                onChange={(e) => rulesForm.setData('min_prize_dollars', e.target.value)}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Max Prize (USD)</Label>
                                            <Input
                                                type="number"
                                                min={50}
                                                value={rulesForm.data.max_prize_dollars}
                                                onChange={(e) => rulesForm.setData('max_prize_dollars', e.target.value)}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Withdraw Refund (%)</Label>
                                            <Input
                                                type="number"
                                                min={0}
                                                max={100}
                                                value={rulesForm.data.refund_percent_on_withdraw}
                                                onChange={(e) => rulesForm.setData('refund_percent_on_withdraw', e.target.value)}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Max Duration (Days)</Label>
                                            <Input
                                                type="number"
                                                min={3}
                                                max={60}
                                                value={rulesForm.data.max_duration_days}
                                                onChange={(e) => rulesForm.setData('max_duration_days', e.target.value)}
                                            />
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap gap-4 pt-1 text-xs">
                                        <label className="flex cursor-pointer items-center gap-2">
                                            <Checkbox
                                                checked={rulesForm.data.contests_enabled}
                                                onCheckedChange={(v) => rulesForm.setData('contests_enabled', Boolean(v))}
                                            />
                                            Allow new contests
                                        </label>
                                        <label className="flex cursor-pointer items-center gap-2">
                                            <Checkbox
                                                checked={rulesForm.data.refund_bidcoins_on_cancel}
                                                onCheckedChange={(v) => rulesForm.setData('refund_bidcoins_on_cancel', Boolean(v))}
                                            />
                                            Auto-refund Bidcoins when contest cancelled
                                        </label>
                                    </div>

                                    <Button type="submit" disabled={rulesForm.processing} variant="outline" className="w-full">
                                        <Save className="size-4" />
                                        Save Contest Rules
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        {/* Pack Pricing Table */}
                        <Card className="lg:col-span-2">
                            <CardHeader>
                                <CardTitle className="text-lg">Bidcoin Store Pack Pricing</CardTitle>
                                <CardDescription>Customize base Bidcoins, bonus Bidcoins, and USD pricing for seller packs.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        packsForm.put(route('admin.bidcoins.packs.update'), { preserveScroll: true });
                                    }}
                                    className="space-y-3"
                                >
                                    <div className="grid gap-3 md:grid-cols-3">
                                        {packsForm.data.packs.map((pack, idx) => (
                                            <div key={pack.key} className="space-y-2 rounded-lg border p-3 text-xs">
                                                <p className="font-mono font-semibold uppercase">{pack.key}</p>
                                                <div className="space-y-1">
                                                    <Label className="text-xs">Label</Label>
                                                    <Input
                                                        value={pack.label}
                                                        onChange={(e) => {
                                                            const next = [...packsForm.data.packs];
                                                            next[idx] = { ...next[idx], label: e.target.value };
                                                            packsForm.setData('packs', next);
                                                        }}
                                                    />
                                                </div>
                                                <div className="grid grid-cols-3 gap-2">
                                                    <div>
                                                        <Label className="text-[11px]">Base BC</Label>
                                                        <Input
                                                            type="number"
                                                            value={pack.bidcoins}
                                                            onChange={(e) => {
                                                                const next = [...packsForm.data.packs];
                                                                next[idx] = { ...next[idx], bidcoins: e.target.value };
                                                                packsForm.setData('packs', next);
                                                            }}
                                                        />
                                                    </div>
                                                    <div>
                                                        <Label className="text-[11px]">Bonus BC</Label>
                                                        <Input
                                                            type="number"
                                                            value={pack.bonus_bidcoins}
                                                            onChange={(e) => {
                                                                const next = [...packsForm.data.packs];
                                                                next[idx] = { ...next[idx], bonus_bidcoins: e.target.value };
                                                                packsForm.setData('packs', next);
                                                            }}
                                                        />
                                                    </div>
                                                    <div>
                                                        <Label className="text-[11px]">USD ($)</Label>
                                                        <Input
                                                            type="number"
                                                            step="0.5"
                                                            value={pack.price_dollars}
                                                            onChange={(e) => {
                                                                const next = [...packsForm.data.packs];
                                                                next[idx] = { ...next[idx], price_dollars: e.target.value };
                                                                packsForm.setData('packs', next);
                                                            }}
                                                        />
                                                    </div>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                    <Button type="submit" disabled={packsForm.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                                        <Save className="size-4" />
                                        Save Pack Pricing
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Global Bidcoin Transactions Ledger */}
                <Card>
                    <CardHeader className="flex flex-col justify-between gap-3 md:flex-row md:items-center">
                        <div>
                            <CardTitle className="text-lg">Global Bidcoin Ledger</CardTitle>
                            <CardDescription>Complete real-time ledger across all sellers, bids, boosts, purchases, refunds, and admin grants.</CardDescription>
                        </div>

                        <div className="flex flex-wrap gap-2">
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    applyFilter({ q });
                                }}
                                className="relative"
                            >
                                <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                                <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search user or note..." className="w-56 pl-9" />
                            </form>
                            <select
                                value={filters.type}
                                onChange={(e) => applyFilter({ type: e.target.value })}
                                className="border-input bg-background h-9 rounded-md border px-3 text-xs"
                            >
                                <option value="all">All Types</option>
                                <option value="pack_purchase">Pack Purchases</option>
                                <option value="contest_bid">Contest Bids</option>
                                <option value="contest_bid_boost">Bid Boosts</option>
                                <option value="contest_refund">Contest Refunds</option>
                                <option value="admin_grant">Admin Grants</option>
                                <option value="admin_deduct">Admin Deductions</option>
                            </select>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-3">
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
                                                    <p className="font-medium">
                                                        {tx.user?.name}{' '}
                                                        <span className="text-muted-foreground text-xs">(@{tx.user?.username})</span>
                                                    </p>
                                                    <p className="text-muted-foreground text-xs">{tx.description}</p>
                                                </div>
                                            </div>
                                            <div className="text-right">
                                                <p className={`font-display font-bold ${positive ? 'text-emerald-600 dark:text-emerald-400' : ''}`}>
                                                    {positive ? `+${tx.delta}` : tx.delta} BC
                                                </p>
                                                <p className="text-muted-foreground text-xs">
                                                    Bal: {tx.balance_after} BC
                                                    {tx.amount_cents ? ` · ${formatMoneyCents(tx.amount_cents)}` : ''}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <p className="text-muted-foreground py-8 text-center text-sm">No Bidcoin ledger entries match your query.</p>
                        )}
                        <PaginationBar pagination={pagination} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
