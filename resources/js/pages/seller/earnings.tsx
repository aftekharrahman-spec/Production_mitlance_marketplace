import { PaginationBar, WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type PaginationMeta } from '@/types/job';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowDownLeft,
    ArrowUpRight,
    BadgeDollarSign,
    Building2,
    CheckCircle2,
    Clock,
    CreditCard,
    ExternalLink,
    Plus,
    ShieldCheck,
    Trash2,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';

interface Balances {
    pending_clearance_cents: number;
    available_cents: number;
    lifetime_net_cents: number;
    pending_withdrawal_cents: number;
    withdrawn_total_cents: number;
}

interface WithdrawalRules {
    min_withdrawal_cents: number;
    max_withdrawal_cents: number;
    payout_fee_cents: number;
    require_kyc_approved: boolean;
}

interface ClearanceItem {
    id: number;
    amount_cents: number;
    description: string;
    available_at: string | null;
    created_at: string | null;
}

interface PayoutMethodRow {
    id: number;
    type: string;
    type_label: string;
    label: string;
    currency: string;
    masked_account: string;
    is_default: boolean;
    is_verified: boolean;
}

interface WithdrawalRow {
    id: number;
    withdrawal_number: string;
    amount_cents: number;
    fee_cents: number;
    net_payout_cents: number;
    currency: string;
    payout_method: {
        id: number;
        type: string;
        type_label: string;
        label: string;
        masked_account: string;
    };
    status: string;
    status_label: string;
    seller_note: string | null;
    admin_note: string | null;
    provider_reference: string | null;
    can_cancel: boolean;
    paid_at: string | null;
    created_at: string | null;
}

interface LedgerRow {
    id: number;
    direction: 'debit' | 'credit';
    bucket: string;
    entry_type: string;
    entry_label: string;
    amount_cents: number;
    description: string;
    available_at: string | null;
    created_at: string | null;
}

const WITHDRAWAL_TONES: Record<string, string> = {
    pending: 'bg-amber-500/12 text-amber-700 dark:text-amber-300 border-amber-500/30',
    approved: 'bg-sky-500/12 text-sky-700 dark:text-sky-300 border-sky-500/30',
    paid: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
    rejected: 'bg-rose-500/12 text-rose-700 dark:text-rose-300 border-rose-500/30',
    cancelled: 'bg-muted text-muted-foreground border-border',
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Earnings & Wallet', href: '/seller/earnings' }];

export default function SellerEarnings({
    balances,
    withdrawalRules,
    kycApproved,
    stripeConnect,
    clearanceSchedule,
    payoutMethods,
    withdrawals,
    withdrawalsPagination,
    ledgerEntries,
}: {
    balances: Balances;
    withdrawalRules: WithdrawalRules;
    kycApproved: boolean;
    stripeConnect?: {
        enabled: boolean;
        is_live: boolean;
        has_account: boolean;
        is_verified: boolean;
        masked_account: string | null;
    };
    clearanceSchedule: ClearanceItem[];
    payoutMethods: PayoutMethodRow[];
    withdrawals: WithdrawalRow[];
    withdrawalsPagination: PaginationMeta;
    ledgerEntries: LedgerRow[];
}) {
    const { isBaseUsd, formatUsd, formatDisplayMoney } = useCurrency();
    const [showNewMethodForm, setShowNewMethodForm] = useState(payoutMethods.length === 0);
    const [connectingStripe, setConnectingStripe] = useState(false);

    const launchStripeConnect = () => {
        if (connectingStripe) return;
        setConnectingStripe(true);
        router.post(route('seller.payout-methods.stripe.connect'), {}, { onFinish: () => setConnectingStripe(false) });
    };

    const defaultMethod = payoutMethods.find((m) => m.is_default) ?? payoutMethods[0];

    const withdrawForm = useForm({
        payout_method_id: defaultMethod ? String(defaultMethod.id) : '',
        amount_dollars: balances.available_cents >= withdrawalRules.min_withdrawal_cents ? (balances.available_cents / 100).toFixed(2) : '',
        seller_note: '',
    });

    const methodForm = useForm({
        type: 'stripe_connect',
        label: '',
        account_identifier: '',
        make_default: true,
    });

    const submitWithdrawal = (e: React.FormEvent) => {
        e.preventDefault();
        withdrawForm.post(route('seller.withdrawals.store'), {
            preserveScroll: true,
            onSuccess: () => withdrawForm.setData('seller_note', ''),
        });
    };

    const submitMethod = (e: React.FormEvent) => {
        e.preventDefault();
        methodForm.post(route('seller.payout-methods.store'), {
            preserveScroll: true,
            onSuccess: () => {
                methodForm.reset();
                setShowNewMethodForm(false);
            },
        });
    };

    const canWithdraw =
        (!withdrawalRules.require_kyc_approved || kycApproved) &&
        payoutMethods.length > 0 &&
        balances.available_cents >= withdrawalRules.min_withdrawal_cents;

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Earnings, Clearance & Withdrawals" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Seller Earnings &amp; Wallet</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Track escrow clearance dates, withdraw available USD funds, and manage verified payout accounts.
                        </p>
                    </div>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={route('seller.onboarding.show')}>
                            <ShieldCheck className="text-brand-500 size-4" />
                            KYC &amp; Tax Settings
                        </Link>
                    </Button>
                </div>

                {/* Wallet KPIs */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        {
                            label: 'Available to Withdraw',
                            cents: balances.available_cents,
                            hint: 'Ready now in USD',
                            tone: 'text-emerald-600 dark:text-emerald-400',
                            icon: Wallet,
                        },
                        {
                            label: 'Pending Clearance',
                            cents: balances.pending_clearance_cents,
                            hint: 'Holding window active',
                            tone: 'text-amber-600 dark:text-amber-400',
                            icon: Clock,
                        },
                        {
                            label: 'Withdrawn to Date',
                            cents: balances.withdrawn_total_cents,
                            hint: `${formatUsd(balances.pending_withdrawal_cents)} in review`,
                            tone: 'text-brand-600 dark:text-brand-400',
                            icon: Building2,
                        },
                        {
                            label: 'Lifetime Net Earnings',
                            cents: balances.lifetime_net_cents,
                            hint: 'Orders + contracts settled',
                            tone: 'text-foreground',
                            icon: BadgeDollarSign,
                        },
                    ].map((kpi) => {
                        const Icon = kpi.icon;
                        return (
                            <Card key={kpi.label}>
                                <CardContent className="p-5">
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground text-xs font-medium">{kpi.label}</span>
                                        <Icon className="text-muted-foreground size-4" />
                                    </div>
                                    <p className={`font-display mt-2 text-2xl font-extrabold ${kpi.tone}`}>{formatUsd(kpi.cents)}</p>
                                    {!isBaseUsd && <p className="text-muted-foreground text-xs">≈ {formatDisplayMoney(kpi.cents)} display</p>}
                                    <p className="text-muted-foreground mt-1 text-xs">{kpi.hint}</p>
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Withdraw Form */}
                    <div className="space-y-6 lg:col-span-5">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">Request a Withdrawal</CardTitle>
                                <CardDescription>
                                    Minimum withdrawal {formatUsd(withdrawalRules.min_withdrawal_cents)} · Settled in USD
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {withdrawalRules.require_kyc_approved && !kycApproved && (
                                    <div className="mb-4 flex items-start gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-800 dark:text-amber-200">
                                        <AlertCircle className="mt-0.5 size-4 shrink-0" />
                                        <div>
                                            <p className="font-semibold">KYC Verification Required</p>
                                            <p className="mt-0.5">
                                                Approve your identity verification in{' '}
                                                <Link href={route('seller.onboarding.show')} className="underline">
                                                    Seller Onboarding
                                                </Link>{' '}
                                                before submitting withdrawals.
                                            </p>
                                        </div>
                                    </div>
                                )}

                                <form onSubmit={submitWithdrawal} className="space-y-4">
                                    {(withdrawForm.errors as Record<string, string>).kyc && (
                                        <p className="text-xs text-rose-500">{(withdrawForm.errors as Record<string, string>).kyc}</p>
                                    )}

                                    <div className="space-y-1.5">
                                        <Label htmlFor="payout_method_id">Destination Payout Account</Label>
                                        <select
                                            id="payout_method_id"
                                            value={withdrawForm.data.payout_method_id}
                                            onChange={(e) => withdrawForm.setData('payout_method_id', e.target.value)}
                                            className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                                        >
                                            {payoutMethods.length === 0 && <option value="">No payout methods saved</option>}
                                            {payoutMethods.map((pm) => (
                                                <option key={pm.id} value={pm.id}>
                                                    {pm.label} ({pm.type_label} · {pm.masked_account})
                                                </option>
                                            ))}
                                        </select>
                                        {withdrawForm.errors.payout_method_id && (
                                            <p className="text-xs text-rose-500">{withdrawForm.errors.payout_method_id}</p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="amount_dollars">Amount (USD)</Label>
                                        <Input
                                            id="amount_dollars"
                                            type="number"
                                            step="0.01"
                                            min={withdrawalRules.min_withdrawal_cents / 100}
                                            value={withdrawForm.data.amount_dollars}
                                            onChange={(e) => withdrawForm.setData('amount_dollars', e.target.value)}
                                            placeholder="20.00"
                                        />
                                        {withdrawForm.errors.amount_dollars && (
                                            <p className="text-xs text-rose-500">{withdrawForm.errors.amount_dollars}</p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="seller_note">Payout Memo (optional)</Label>
                                        <Textarea
                                            id="seller_note"
                                            rows={2}
                                            value={withdrawForm.data.seller_note}
                                            onChange={(e) => withdrawForm.setData('seller_note', e.target.value)}
                                            placeholder="Optional reference for finance team..."
                                        />
                                    </div>

                                    <Button
                                        type="submit"
                                        disabled={withdrawForm.processing || !canWithdraw}
                                        className="bg-brand-600 hover:bg-brand-700 w-full text-white"
                                    >
                                        {withdrawForm.processing ? 'Submitting Request...' : 'Submit Withdrawal Request'}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        {/* Payout Methods */}
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between gap-2">
                                <div>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <CreditCard className="text-brand-500 size-4" />
                                        Payout Methods
                                    </CardTitle>
                                    <CardDescription>Encrypted account credentials stored securely.</CardDescription>
                                </div>
                                <Button type="button" size="sm" variant="outline" onClick={() => setShowNewMethodForm((prev) => !prev)}>
                                    <Plus className="size-3.5" />
                                    Add Account
                                </Button>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {stripeConnect?.enabled && (
                                    <div className="rounded-xl border border-indigo-500/35 bg-indigo-500/8 p-3.5 text-xs">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="font-semibold text-indigo-700 dark:text-indigo-300">
                                                Official Stripe Connect Express
                                            </span>
                                            {stripeConnect.is_verified ? (
                                                <Badge className="bg-emerald-600 text-white">Verified Payouts</Badge>
                                            ) : stripeConnect.has_account ? (
                                                <Badge variant="outline" className="border-amber-500/40 text-amber-700 dark:text-amber-300">
                                                    Onboarding Incomplete
                                                </Badge>
                                            ) : (
                                                <Badge variant="outline">Recommended</Badge>
                                            )}
                                        </div>
                                        <p className="text-muted-foreground mt-1 leading-relaxed">
                                            {stripeConnect.is_verified
                                                ? `Your Stripe Express account (${stripeConnect.masked_account}) is verified for automatic transfers on approved withdrawals.`
                                                : 'Connect your bank or debit account directly via Stripe’s official hosted onboarding for fast automated payouts.'}
                                        </p>
                                        {!stripeConnect.is_verified && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                disabled={connectingStripe}
                                                onClick={launchStripeConnect}
                                                className="mt-2.5 w-full bg-indigo-600 text-white hover:bg-indigo-700"
                                            >
                                                <ExternalLink className="size-3.5" />
                                                {connectingStripe
                                                    ? 'Redirecting to Stripe...'
                                                    : stripeConnect.has_account
                                                      ? 'Complete Stripe Express Onboarding'
                                                      : 'Connect with Stripe Express'}
                                            </Button>
                                        )}
                                    </div>
                                )}

                                {payoutMethods.map((pm) => (
                                    <div key={pm.id} className="flex items-center justify-between gap-3 rounded-lg border p-3 text-xs">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="truncate font-semibold">{pm.label}</span>
                                                {pm.is_default && <Badge variant="secondary">Default</Badge>}
                                                {pm.is_verified && (
                                                    <Badge variant="outline" className="border-emerald-500/40 text-emerald-600 dark:text-emerald-400">
                                                        Verified
                                                    </Badge>
                                                )}
                                            </div>
                                            <p className="text-muted-foreground mt-0.5">
                                                {pm.type_label} · <span className="font-mono">{pm.masked_account}</span>
                                            </p>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-1">
                                            {!pm.is_default && (
                                                <>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => router.post(route('seller.payout-methods.default', pm.id))}
                                                    >
                                                        Make Default
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        onClick={() => router.delete(route('seller.payout-methods.destroy', pm.id))}
                                                    >
                                                        <Trash2 className="size-3.5 text-rose-500" />
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </div>
                                ))}

                                {showNewMethodForm && (
                                    <form onSubmit={submitMethod} className="bg-muted/30 space-y-3 rounded-xl border p-3.5 text-xs">
                                        <div className="space-y-1">
                                            <Label htmlFor="pm-type" className="text-xs">
                                                Provider
                                            </Label>
                                            <select
                                                id="pm-type"
                                                value={methodForm.data.type}
                                                onChange={(e) => methodForm.setData('type', e.target.value)}
                                                className="border-input bg-background h-9 w-full rounded-md border px-2.5 text-xs"
                                            >
                                                <option value="stripe_connect">Stripe Connect</option>
                                                <option value="paypal">PayPal</option>
                                                <option value="bank_transfer">Bank Transfer (SWIFT / Local)</option>
                                            </select>
                                        </div>
                                        <div className="space-y-1">
                                            <Label htmlFor="pm-label" className="text-xs">
                                                Nickname / Label
                                            </Label>
                                            <Input
                                                id="pm-label"
                                                className="h-9 text-xs"
                                                value={methodForm.data.label}
                                                onChange={(e) => methodForm.setData('label', e.target.value)}
                                                placeholder="e.g., Wise USD Business Account"
                                            />
                                            {methodForm.errors.label && <p className="text-rose-500">{methodForm.errors.label}</p>}
                                        </div>
                                        <div className="space-y-1">
                                            <Label htmlFor="pm-acct" className="text-xs">
                                                Account / Email / IBAN
                                            </Label>
                                            <Input
                                                id="pm-acct"
                                                className="h-9 text-xs"
                                                value={methodForm.data.account_identifier}
                                                onChange={(e) => methodForm.setData('account_identifier', e.target.value)}
                                                placeholder="Account ID, PayPal email, or IBAN"
                                            />
                                            {methodForm.errors.account_identifier && (
                                                <p className="text-rose-500">{methodForm.errors.account_identifier}</p>
                                            )}
                                        </div>
                                        <Button type="submit" size="sm" disabled={methodForm.processing} className="w-full">
                                            Save Payout Account
                                        </Button>
                                    </form>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    {/* Right: Clearance Schedule, Withdrawals History, Wallet Ledger */}
                    <div className="space-y-6 lg:col-span-7">
                        {clearanceSchedule.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Clock className="size-4 text-amber-500" />
                                        Upcoming Clearance Schedule
                                    </CardTitle>
                                    <CardDescription>Released escrow earnings automatically settle once clearance matures.</CardDescription>
                                </CardHeader>
                                <CardContent className="divide-y rounded-lg border px-4">
                                    {clearanceSchedule.map((item) => (
                                        <div key={item.id} className="flex items-center justify-between gap-4 py-3 text-sm">
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">{item.description}</p>
                                                <p className="text-muted-foreground text-xs">
                                                    Clears: {item.available_at ? new Date(item.available_at).toLocaleDateString() : 'Scheduled'}
                                                </p>
                                            </div>
                                            <span className="font-display shrink-0 font-bold text-amber-600 dark:text-amber-400">
                                                +{formatUsd(item.amount_cents)}
                                            </span>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">Withdrawal History</CardTitle>
                                <CardDescription>Track payout requests, admin approvals, and bank remittance references.</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {withdrawals.length > 0 ? (
                                    <div className="divide-y rounded-lg border">
                                        {withdrawals.map((w) => (
                                            <div key={w.id} className="flex flex-col justify-between gap-3 p-4 sm:flex-row sm:items-center">
                                                <div className="space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-mono text-xs font-semibold">{w.withdrawal_number}</span>
                                                        <WorkflowStatusBadge
                                                            status={w.status}
                                                            label={w.status_label}
                                                            className={WITHDRAWAL_TONES[w.status]}
                                                        />
                                                    </div>
                                                    <p className="text-xs font-medium">
                                                        {w.payout_method.label} ({w.payout_method.type_label} · {w.payout_method.masked_account})
                                                    </p>
                                                    {w.provider_reference && (
                                                        <p className="text-muted-foreground font-mono text-[11px]">Ref: {w.provider_reference}</p>
                                                    )}
                                                    {w.admin_note && <p className="text-muted-foreground text-xs">Note: {w.admin_note}</p>}
                                                </div>

                                                <div className="flex items-center gap-3">
                                                    <div className="text-right">
                                                        <p className="font-display font-bold">{formatUsd(w.net_payout_cents)}</p>
                                                        {!isBaseUsd && (
                                                            <p className="text-muted-foreground text-[11px]">
                                                                ≈ {formatDisplayMoney(w.net_payout_cents)}
                                                            </p>
                                                        )}
                                                    </div>
                                                    {w.can_cancel && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => router.post(route('seller.withdrawals.cancel', w.id))}
                                                        >
                                                            Cancel
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="border-dashed py-8 text-center text-sm">
                                        <CheckCircle2 className="text-muted-foreground/50 mx-auto mb-2 size-8" />
                                        <p className="text-muted-foreground">No withdrawal requests submitted yet.</p>
                                    </div>
                                )}

                                <PaginationBar pagination={withdrawalsPagination} />
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">Immutable Wallet Ledger</CardTitle>
                                <CardDescription>Latest credits, clearance settlements, and payout holds in your USD wallet.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                {ledgerEntries.length > 0 ? (
                                    <div className="divide-y rounded-lg border">
                                        {ledgerEntries.map((entry) => {
                                            const isCredit = entry.direction === 'credit';
                                            return (
                                                <div key={entry.id} className="flex items-center justify-between gap-4 px-4 py-3 text-sm">
                                                    <div className="flex min-w-0 items-center gap-3">
                                                        <div
                                                            className={`flex size-8 shrink-0 items-center justify-center rounded-full ${
                                                                isCredit
                                                                    ? 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-400'
                                                                    : 'bg-rose-500/12 text-rose-600 dark:text-rose-400'
                                                            }`}
                                                        >
                                                            {isCredit ? <ArrowDownLeft className="size-4" /> : <ArrowUpRight className="size-4" />}
                                                        </div>
                                                        <div className="min-w-0">
                                                            <p className="truncate font-medium">{entry.description}</p>
                                                            <p className="text-muted-foreground text-xs">
                                                                {entry.entry_label} · {entry.bucket.replaceAll('_', ' ')}
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <span
                                                        className={`font-display shrink-0 font-bold ${
                                                            isCredit ? 'text-emerald-600 dark:text-emerald-400' : 'text-foreground'
                                                        }`}
                                                    >
                                                        {isCredit ? '+' : '-'}
                                                        {formatUsd(entry.amount_cents)}
                                                    </span>
                                                </div>
                                            );
                                        })}
                                    </div>
                                ) : (
                                    <p className="text-muted-foreground py-6 text-center text-sm">
                                        Complete orders or contract milestones to populate your wallet ledger.
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
