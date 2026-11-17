import { PaginationBar, WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { formatMoneyCents, type PaginationMeta, type ProposalSummary } from '@/types/job';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, ExternalLink, FileSearch, ScrollText, Sparkles } from 'lucide-react';

interface SellerProposalRow extends ProposalSummary {
    job: {
        id: number;
        title: string;
        slug: string;
        contract_type: 'fixed' | 'hourly';
        status: string;
        status_label: string;
        category_name: string;
    };
    contract_number: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Proposals', href: '/seller/proposals' }];

export default function SellerProposals({
    connectsBalance,
    proposals,
    pagination,
}: {
    connectsBalance: number;
    proposals: SellerProposalRow[];
    pagination: PaginationMeta;
}) {
    const withdraw = (proposalId: number) => {
        router.post(route('proposals.withdraw', proposalId));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="My Submitted Proposals" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">My Proposals</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Track your submitted job bids, shortlist updates, Connects spent, and hired contracts.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        <Button variant="outline" asChild>
                            <Link href={route('seller.connects.index')}>
                                <Sparkles className="text-brand-500 size-4" />
                                {connectsBalance} Connects
                            </Link>
                        </Button>
                        <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                            <Link href={route('jobs.index')}>
                                <FileSearch className="size-4" />
                                Find More Work
                            </Link>
                        </Button>
                    </div>
                </div>

                {proposals.length > 0 ? (
                    <div className="space-y-4">
                        {proposals.map((proposal) => (
                            <Card key={proposal.id}>
                                <CardContent className="flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                                    <div className="min-w-0 space-y-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <WorkflowStatusBadge status={proposal.status} label={proposal.status_label} />
                                            <Badge variant="outline">Job: {proposal.job.status_label}</Badge>
                                            <span className="text-muted-foreground text-xs">{proposal.job.category_name}</span>
                                        </div>

                                        <Link href={route('jobs.show', proposal.job.slug)} className="block truncate">
                                            <h2 className="font-display hover:text-brand-600 dark:hover:text-brand-400 truncate text-lg font-bold transition-colors">
                                                {proposal.job.title}
                                            </h2>
                                        </Link>

                                        <div className="text-muted-foreground flex flex-wrap items-center gap-4 text-xs">
                                            <span className="font-semibold text-emerald-600 dark:text-emerald-400">
                                                Bid: {formatMoneyCents(proposal.bid_amount_cents)}
                                                {proposal.job.contract_type === 'hourly' ? '/hr' : ''}
                                            </span>
                                            <span>{proposal.connects_spent} Connects spent</span>
                                            {proposal.contract_number && (
                                                <span className="text-foreground font-mono font-semibold">{proposal.contract_number}</span>
                                            )}
                                        </div>

                                        {proposal.buyer_note && (
                                            <p className="text-muted-foreground bg-muted/40 rounded-md px-2.5 py-1.5 text-xs">
                                                Client note: {proposal.buyer_note}
                                            </p>
                                        )}
                                    </div>

                                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                                        <Button variant="outline" size="sm" asChild>
                                            <Link href={route('jobs.show', proposal.job.slug)}>
                                                <ExternalLink className="size-3.5" />
                                                View Job
                                            </Link>
                                        </Button>

                                        {proposal.contract_id && (
                                            <Button size="sm" asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                                <Link href={route('contracts.show', proposal.contract_id)}>
                                                    Open Contract
                                                    <ArrowRight className="size-3.5" />
                                                </Link>
                                            </Button>
                                        )}

                                        {['submitted', 'shortlisted', 'interviewing'].includes(proposal.status) && (
                                            <Button type="button" variant="ghost" size="sm" onClick={() => withdraw(proposal.id)}>
                                                Withdraw
                                            </Button>
                                        )}
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                ) : (
                    <Card className="border-dashed p-12 text-center">
                        <ScrollText className="text-muted-foreground/60 mx-auto mb-3 size-10" />
                        <p className="font-semibold">No proposals submitted yet</p>
                        <p className="text-muted-foreground mx-auto mt-1 max-w-md text-sm">
                            Browse open client briefs on the job board and submit milestone proposals using your Connects balance.
                        </p>
                        <Button asChild className="bg-brand-600 hover:bg-brand-700 mt-4 text-white">
                            <Link href={route('jobs.index')}>Browse Open Jobs</Link>
                        </Button>
                    </Card>
                )}

                <PaginationBar pagination={pagination} />
            </div>
        </AppLayout>
    );
}
