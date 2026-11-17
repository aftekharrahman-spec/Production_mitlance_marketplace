import { PaginationBar, WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type PaginationMeta } from '@/types/job';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, CheckCircle2, Gavel, Lock } from 'lucide-react';

interface StaffDisputeRow {
    id: number;
    dispute_number: string;
    status: string;
    status_label: string;
    reason_category: string;
    summary: string;
    escrow_amount_cents: number;
    resolution_label: string | null;
    target_label: string;
    buyer_name: string;
    seller_name: string;
    assigned_agent_name: string | null;
    created_at: string | null;
}

const DISPUTE_TONES: Record<string, string> = {
    open: 'bg-amber-500/12 text-amber-700 dark:text-amber-300 border-amber-500/30',
    under_review: 'bg-sky-500/12 text-sky-700 dark:text-sky-300 border-sky-500/30',
    escalated: 'bg-rose-500/12 text-rose-700 dark:text-rose-300 border-rose-500/30',
    resolved: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
    closed: 'bg-muted text-muted-foreground border-border',
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Support Desk', href: '/support' },
    { title: 'Disputes Queue', href: '/support/disputes' },
];

export default function SupportDisputesQueue({
    statusFilter,
    summary,
    disputes,
    pagination,
}: {
    statusFilter: string;
    summary: { open_count: number; escalated_count: number; resolved_count: number; escrow_disputed_cents: number };
    disputes: StaffDisputeRow[];
    pagination: PaginationMeta;
}) {
    const { formatUsd } = useCurrency();

    const setStatus = (next: string) => {
        router.get(route('support.disputes.index'), { status: next }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="support">
            <Head title="Dispute Mediation Queue" />

            <div className="space-y-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Dispute Mediation &amp; Resolution Queue</h1>
                        <p className="text-muted-foreground text-sm">
                            Review evidence threads, mediate between buyers and sellers, escalate complex cases, and settle frozen escrow.
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {[
                            { key: 'active', label: `Active (${summary.open_count + summary.escalated_count})` },
                            { key: 'escalated', label: `Escalated (${summary.escalated_count})` },
                            { key: 'resolved', label: 'Resolved' },
                            { key: 'closed', label: 'Withdrawn' },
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

                {/* KPI Strip */}
                <div className="grid gap-4 sm:grid-cols-4">
                    <Card>
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-muted-foreground text-xs">Open / Mediating</p>
                                <p className="font-display mt-1 text-2xl font-extrabold text-amber-600 dark:text-amber-400">{summary.open_count}</p>
                            </div>
                            <Gavel className="size-7 text-amber-500/70" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-muted-foreground text-xs">Escalated to Admin</p>
                                <p className="font-display mt-1 text-2xl font-extrabold text-rose-600 dark:text-rose-400">
                                    {summary.escalated_count}
                                </p>
                            </div>
                            <AlertTriangle className="size-7 text-rose-500/70" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-muted-foreground text-xs">Disputed Escrow</p>
                                <p className="font-display mt-1 text-2xl font-extrabold">{formatUsd(summary.escrow_disputed_cents)}</p>
                            </div>
                            <Lock className="text-brand-500/70 size-7" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-muted-foreground text-xs">Resolved Cases</p>
                                <p className="font-display mt-1 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                    {summary.resolved_count}
                                </p>
                            </div>
                            <CheckCircle2 className="size-7 text-emerald-500/70" />
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">Cases</CardTitle>
                        <CardDescription>Open any case room to post mediation updates, escalate, or resolve escrow.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {disputes.length > 0 ? (
                            <div className="divide-y rounded-lg border">
                                {disputes.map((d) => (
                                    <div key={d.id} className="flex flex-col justify-between gap-3 p-4 sm:flex-row sm:items-center">
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                                <span className="font-mono font-bold">{d.dispute_number}</span>
                                                <WorkflowStatusBadge status={d.status} label={d.status_label} className={DISPUTE_TONES[d.status]} />
                                                <span className="text-muted-foreground">{d.target_label}</span>
                                            </div>
                                            <p className="font-semibold">{d.summary}</p>
                                            <p className="text-muted-foreground text-xs">
                                                {d.buyer_name} vs. {d.seller_name}
                                                {d.assigned_agent_name ? ` · Agent: ${d.assigned_agent_name}` : ''}
                                            </p>
                                        </div>

                                        <div className="flex shrink-0 items-center gap-3">
                                            <span className="font-display font-bold">{formatUsd(d.escrow_amount_cents)}</span>
                                            <Button size="sm" asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                                <Link href={route('disputes.show', d.id)}>
                                                    Inspect
                                                    <ArrowRight className="size-3.5" />
                                                </Link>
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-muted-foreground py-8 text-center text-sm">No disputes in this queue filter.</p>
                        )}
                        <PaginationBar pagination={pagination} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
