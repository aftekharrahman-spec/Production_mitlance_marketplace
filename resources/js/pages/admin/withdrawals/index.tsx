import { PaginationBar, WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type PaginationMeta } from '@/types/job';
import { Head, router } from '@inertiajs/react';
import { CheckCircle2, Clock, ShieldCheck, Wallet, XCircle } from 'lucide-react';
import { useState } from 'react';

interface AdminWithdrawalRow {
    id: number;
    withdrawal_number: string;
    amount_cents: number;
    fee_cents: number;
    net_payout_cents: number;
    currency: string;
    status: string;
    status_label: string;
    payout_method: {
        id: number;
        type: string;
        type_label: string;
        label: string;
        masked_account: string;
    };
    payout_method_verified?: boolean;
    can_auto_stripe_transfer?: boolean;
    seller_note: string | null;
    admin_note: string | null;
    provider_reference: string | null;
    seller: {
        id: number;
        name: string;
        username: string | null;
        email: string;
        country_code: string | null;
    };
    reviewer_name: string | null;
    paid_at: string | null;
    created_at: string | null;
}

const WITHDRAWAL_TONES: Record<string, string> = {
    pending: 'bg-amber-500/12 text-amber-700 dark:text-amber-300 border-amber-500/30',
    approved: 'bg-sky-500/12 text-sky-700 dark:text-sky-300 border-sky-500/30',
    paid: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
    rejected: 'bg-rose-500/12 text-rose-700 dark:text-rose-300 border-rose-500/30',
    cancelled: 'bg-muted text-muted-foreground border-border',
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'Withdrawals Queue', href: '/admin/withdrawals' },
];

export default function AdminWithdrawalsIndex({
    statusFilter,
    stripeConnectPayoutsEnabled = false,
    stripeLiveMode = false,
    summary,
    withdrawals,
    pagination,
}: {
    statusFilter: string;
    stripeConnectPayoutsEnabled?: boolean;
    stripeLiveMode?: boolean;
    summary: { pending_count: number; pending_cents: number; paid_count: number; paid_cents: number };
    withdrawals: AdminWithdrawalRow[];
    pagination: PaginationMeta;
}) {
    const { formatUsd } = useCurrency();
    const [activeAction, setActiveAction] = useState<{ id: number; type: 'approve' | 'reject' } | null>(null);
    const [providerRef, setProviderRef] = useState('');
    const [adminNote, setAdminNote] = useState('');

    const setStatus = (next: string) => {
        router.get(route('admin.withdrawals.index'), { status: next }, { preserveState: true, replace: true });
    };

    const submitApprove = (withdrawalId: number) => {
        router.post(
            route('admin.withdrawals.approve', withdrawalId),
            { provider_reference: providerRef, admin_note: adminNote },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setActiveAction(null);
                    setProviderRef('');
                    setAdminNote('');
                },
            },
        );
    };

    const submitReject = (withdrawalId: number) => {
        router.post(
            route('admin.withdrawals.reject', withdrawalId),
            { admin_note: adminNote },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setActiveAction(null);
                    setAdminNote('');
                },
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Withdrawals Moderation Queue" />

            <div className="space-y-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Seller Withdrawals Queue</h1>
                        <p className="text-muted-foreground text-sm">
                            Review payout requests, remit external payouts, or reverse rejected requests cleanly to seller wallets.
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {[
                            { key: 'pending', label: `Pending (${summary.pending_count})` },
                            { key: 'paid', label: 'Paid' },
                            { key: 'rejected', label: 'Rejected' },
                            { key: 'cancelled', label: 'Cancelled' },
                            { key: 'all', label: 'All' },
                        ].map((tab) => (
                            <Button
                                key={tab.key}
                                type="button"
                                size="sm"
                                variant={statusFilter === tab.key ? 'default' : 'outline'}
                                onClick={() => setStatus(tab.key)}
                            >
                                {tab.label}
                            </Button>
                        ))}
                    </div>
                </div>

                {/* Summary Strip */}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Card>
                        <CardContent className="flex items-center justify-between p-5">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium">Awaiting Approval</p>
                                <p className="font-display mt-1 text-2xl font-extrabold text-amber-600 dark:text-amber-400">
                                    {formatUsd(summary.pending_cents)}
                                </p>
                                <p className="text-muted-foreground text-xs">{summary.pending_count} requests held in payout clearing</p>
                            </div>
                            <Clock className="size-8 text-amber-500/70" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between p-5">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium">Total Settled Payouts</p>
                                <p className="font-display mt-1 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                    {formatUsd(summary.paid_cents)}
                                </p>
                                <p className="text-muted-foreground text-xs">{summary.paid_count} completed seller payouts</p>
                            </div>
                            <Wallet className="size-8 text-emerald-500/70" />
                        </CardContent>
                    </Card>
                </div>

                {/* Withdrawals Table / Cards */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-lg">
                            <ShieldCheck className="text-brand-500 size-5" />
                            Payout Requests
                        </CardTitle>
                        <CardDescription>Every approval or rejection updates the double-entry ledger atomically.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {withdrawals.length > 0 ? (
                            <div className="divide-y rounded-lg border">
                                {withdrawals.map((w) => (
                                    <div key={w.id} className="space-y-3 p-4">
                                        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                            <div className="space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-mono text-xs font-bold">{w.withdrawal_number}</span>
                                                    <WorkflowStatusBadge
                                                        status={w.status}
                                                        label={w.status_label}
                                                        className={WITHDRAWAL_TONES[w.status]}
                                                    />
                                                    <Badge variant="outline">{w.payout_method.type_label}</Badge>
                                                    {w.can_auto_stripe_transfer && (
                                                        <Badge className="bg-indigo-600 text-white">
                                                            Auto Stripe Transfer ({stripeLiveMode ? 'LIVE' : 'TEST'})
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="text-sm font-semibold">
                                                    {w.seller.name}{' '}
                                                    {w.seller.username && (
                                                        <span className="text-muted-foreground text-xs">(@{w.seller.username})</span>
                                                    )}
                                                </p>
                                                <p className="text-muted-foreground text-xs">
                                                    Destination: {w.payout_method.label} ·{' '}
                                                    <span className="font-mono">{w.payout_method.masked_account}</span>
                                                </p>
                                                {w.seller_note && <p className="text-muted-foreground text-xs">Seller note: {w.seller_note}</p>}
                                                {w.provider_reference && (
                                                    <p className="text-muted-foreground font-mono text-xs">Ref: {w.provider_reference}</p>
                                                )}
                                                {w.admin_note && <p className="text-muted-foreground text-xs">Finance note: {w.admin_note}</p>}
                                            </div>

                                            <div className="flex flex-col items-start gap-2 sm:items-end">
                                                <p className="font-display text-lg font-extrabold text-emerald-600 dark:text-emerald-400">
                                                    {formatUsd(w.net_payout_cents)}
                                                </p>
                                                {w.status === 'pending' && (
                                                    <div className="flex gap-2">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                                                            onClick={() => setActiveAction({ id: w.id, type: 'approve' })}
                                                        >
                                                            <CheckCircle2 className="size-3.5" />
                                                            Approve &amp; Pay
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => setActiveAction({ id: w.id, type: 'reject' })}
                                                        >
                                                            <XCircle className="size-3.5" />
                                                            Reject
                                                        </Button>
                                                    </div>
                                                )}
                                            </div>
                                        </div>

                                        {activeAction?.id === w.id && activeAction.type === 'approve' && (
                                            <div className="space-y-3 rounded-lg border border-emerald-500/30 bg-emerald-500/5 p-3.5 text-xs">
                                                <p className="font-semibold">Confirm Payout Remittance ({w.withdrawal_number})</p>
                                                {w.can_auto_stripe_transfer && stripeConnectPayoutsEnabled && (
                                                    <p className="rounded-md border border-indigo-500/30 bg-indigo-500/10 px-3 py-2 text-indigo-800 dark:text-indigo-200">
                                                        Stripe Connect Auto-Transfer ready: Leave transfer reference empty to automatically execute a
                                                        real Stripe Transfer (<code className="font-mono">tr_...</code>) to this seller’s verified
                                                        Express account.
                                                    </p>
                                                )}
                                                <div className="grid gap-3 sm:grid-cols-2">
                                                    <Input
                                                        placeholder={
                                                            w.can_auto_stripe_transfer
                                                                ? 'Leave blank for automatic Stripe Transfer (tr_...)'
                                                                : 'Provider transfer ref (optional, auto-generated if empty)'
                                                        }
                                                        value={providerRef}
                                                        onChange={(e) => setProviderRef(e.target.value)}
                                                    />
                                                    <Input
                                                        placeholder="Admin internal note (optional)"
                                                        value={adminNote}
                                                        onChange={(e) => setAdminNote(e.target.value)}
                                                    />
                                                </div>
                                                <div className="flex gap-2">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        className="bg-emerald-600 text-white"
                                                        onClick={() => submitApprove(w.id)}
                                                    >
                                                        Confirm Paid
                                                    </Button>
                                                    <Button type="button" size="sm" variant="ghost" onClick={() => setActiveAction(null)}>
                                                        Cancel
                                                    </Button>
                                                </div>
                                            </div>
                                        )}

                                        {activeAction?.id === w.id && activeAction.type === 'reject' && (
                                            <div className="space-y-3 rounded-lg border border-rose-500/30 bg-rose-500/5 p-3.5 text-xs">
                                                <p className="font-semibold">Reject &amp; Return Balance ({w.withdrawal_number})</p>
                                                <Textarea
                                                    rows={2}
                                                    placeholder="Provide clear rejection reason (min 10 characters)..."
                                                    value={adminNote}
                                                    onChange={(e) => setAdminNote(e.target.value)}
                                                />
                                                <div className="flex gap-2">
                                                    <Button type="button" size="sm" variant="destructive" onClick={() => submitReject(w.id)}>
                                                        Reject &amp; Refund Wallet
                                                    </Button>
                                                    <Button type="button" size="sm" variant="ghost" onClick={() => setActiveAction(null)}>
                                                        Cancel
                                                    </Button>
                                                </div>
                                            </div>
                                        )}
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-muted-foreground py-8 text-center text-sm">No withdrawals match the selected status filter.</p>
                        )}

                        <PaginationBar pagination={pagination} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
