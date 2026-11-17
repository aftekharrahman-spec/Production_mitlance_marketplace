import { PaginationBar, WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type PaginationMeta } from '@/types/job';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Gavel, ShieldCheck } from 'lucide-react';

interface MemberDisputeRow {
    id: number;
    dispute_number: string;
    status: string;
    status_label: string;
    reason_category: string;
    summary: string;
    escrow_amount_cents: number;
    resolution_label: string | null;
    target_label: string;
    target_title: string;
    counterparty_name: string;
    created_at: string | null;
}

const DISPUTE_TONES: Record<string, string> = {
    open: 'bg-amber-500/12 text-amber-700 dark:text-amber-300 border-amber-500/30',
    under_review: 'bg-sky-500/12 text-sky-700 dark:text-sky-300 border-sky-500/30',
    escalated: 'bg-rose-500/12 text-rose-700 dark:text-rose-300 border-rose-500/30',
    resolved: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
    closed: 'bg-muted text-muted-foreground border-border',
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Resolution Center', href: '/disputes' }];

export default function DisputesIndex({ disputes, pagination }: { disputes: MemberDisputeRow[]; pagination: PaginationMeta }) {
    const { formatUsd } = useCurrency();

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Disputes & Resolution Center" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="font-display text-2xl font-bold tracking-tight">Disputes &amp; Resolution Center</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Active cases freeze escrow funds while Support mediates and Senior Admins issue binding ledger settlements.
                    </p>
                </div>

                {disputes.length > 0 ? (
                    <div className="space-y-4">
                        {disputes.map((d) => (
                            <Card key={d.id} className="hover:border-brand-500/40 transition-colors">
                                <CardContent className="flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                                    <div className="min-w-0 space-y-1.5">
                                        <div className="flex flex-wrap items-center gap-2 text-xs">
                                            <span className="font-mono font-bold">{d.dispute_number}</span>
                                            <WorkflowStatusBadge status={d.status} label={d.status_label} className={DISPUTE_TONES[d.status]} />
                                            <span className="text-muted-foreground">{d.target_label}</span>
                                        </div>
                                        <h2 className="font-display truncate text-lg font-bold">{d.summary}</h2>
                                        <p className="text-muted-foreground text-xs">
                                            {d.target_title} · With <span className="text-foreground font-medium">{d.counterparty_name}</span>
                                            {d.resolution_label ? ` · Outcome: ${d.resolution_label}` : ''}
                                        </p>
                                    </div>

                                    <div className="flex shrink-0 items-center gap-4">
                                        <div className="text-right">
                                            <p className="text-muted-foreground text-[11px] uppercase">Held Escrow</p>
                                            <p className="font-display text-lg font-extrabold">{formatUsd(d.escrow_amount_cents)}</p>
                                        </div>
                                        <Button size="sm" asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                            <Link href={route('disputes.show', d.id)}>
                                                Open Case Room
                                                <ArrowRight className="size-3.5" />
                                            </Link>
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                ) : (
                    <Card className="border-dashed p-12 text-center">
                        <ShieldCheck className="mx-auto mb-3 size-10 text-emerald-500/70" />
                        <p className="font-semibold">Zero active or past disputes</p>
                        <p className="text-muted-foreground mx-auto mt-1 max-w-md text-sm">
                            All orders and contracts are running smoothly. Disputes can be initiated directly inside any active Order or Contract
                            milestone workspace if mediation is needed.
                        </p>
                        <div className="mt-4 flex justify-center gap-2">
                            <Button variant="outline" asChild>
                                <Link href={route('orders.index')}>
                                    <Gavel className="size-4" />
                                    View Orders
                                </Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={route('contracts.index')}>View Contracts</Link>
                            </Button>
                        </div>
                    </Card>
                )}

                <PaginationBar pagination={pagination} />
            </div>
        </AppLayout>
    );
}
