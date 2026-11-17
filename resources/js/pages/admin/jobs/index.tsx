import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Briefcase, ExternalLink, Search } from 'lucide-react';
import { useState } from 'react';

interface JobRow {
    id: number;
    title: string;
    slug: string;
    category_name: string;
    contract_type: string;
    budget_max_cents: number;
    proposals_count: number;
    status: string;
    status_label: string;
    buyer: { id: number; name: string; username: string | null };
    created_at: string | null;
}

interface Props {
    filters: { status: string; q: string };
    counts: Record<string, number>;
    jobs: JobRow[];
    pagination: { current_page: number; last_page: number; total: number; prev_url: string | null; next_url: string | null };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'Jobs Moderation', href: '/admin/jobs' },
];

export default function AdminJobsIndex({ filters, counts, jobs, pagination }: Props) {
    const { formatUsd } = useCurrency();
    const [q, setQ] = useState(filters.q);

    const moderate = (jobId: number, action: 'close' | 'cancel' | 'reopen') => {
        router.post(route('admin.jobs.moderate', jobId), { action });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Jobs Moderation · Admin" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="font-display text-2xl font-bold tracking-tight">Jobs Moderation Queue</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Review active marketplace briefs, cancel violating listings (with automatic Connects refunds), or reopen closed briefs.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {[
                        { key: 'open', label: `Open (${counts.open ?? 0})` },
                        { key: 'in_review', label: `In Review (${counts.in_review ?? 0})` },
                        { key: 'hired', label: `Hired (${counts.hired ?? 0})` },
                        { key: 'closed', label: `Closed (${counts.closed ?? 0})` },
                        { key: 'cancelled', label: `Cancelled (${counts.cancelled ?? 0})` },
                        { key: 'all', label: 'All' },
                    ].map((tab) => (
                        <Button
                            key={tab.key}
                            size="sm"
                            variant={filters.status === tab.key ? 'default' : 'outline'}
                            onClick={() => router.get(route('admin.jobs.index'), { status: tab.key, q })}
                        >
                            {tab.label}
                        </Button>
                    ))}
                </div>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(route('admin.jobs.index'), { status: filters.status, q: q.trim() });
                    }}
                    className="flex gap-2"
                >
                    <div className="relative max-w-md flex-1">
                        <Search className="text-muted-foreground pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2" />
                        <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search job title or slug..." className="ps-9" />
                    </div>
                    <Button type="submit" size="sm" variant="secondary">
                        Filter
                    </Button>
                </form>

                {jobs.length === 0 ? (
                    <Card className="border-dashed p-10 text-center text-sm">
                        <Briefcase className="text-muted-foreground/60 mx-auto mb-2 size-8" />
                        <p className="font-semibold">No job postings in this queue.</p>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {jobs.map((job) => (
                            <Card key={job.id}>
                                <CardContent className="flex flex-wrap items-center justify-between gap-4 p-4">
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2 text-xs">
                                            <Badge variant="outline">{job.category_name}</Badge>
                                            <Badge variant="secondary">{job.contract_type}</Badge>
                                            <Badge variant="outline">{job.status_label}</Badge>
                                            <span className="text-muted-foreground">{job.proposals_count} proposals</span>
                                        </div>
                                        <p className="font-bold">{job.title}</p>
                                        <p className="text-muted-foreground text-xs">
                                            Buyer: {job.buyer.name} · Budget cap: {formatUsd(job.budget_max_cents)}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button size="sm" variant="outline" asChild>
                                            <Link href={route('jobs.show', job.slug)}>
                                                Preview <ExternalLink className="size-3" />
                                            </Link>
                                        </Button>
                                        {(job.status === 'open' || job.status === 'in_review') && (
                                            <>
                                                <Button size="sm" variant="outline" onClick={() => moderate(job.id, 'close')}>
                                                    Close
                                                </Button>
                                                <Button size="sm" variant="destructive" onClick={() => moderate(job.id, 'cancel')}>
                                                    Cancel &amp; Refund Connects
                                                </Button>
                                            </>
                                        )}
                                        {(job.status === 'closed' || job.status === 'cancelled') && (
                                            <Button size="sm" variant="outline" onClick={() => moderate(job.id, 'reopen')}>
                                                Reopen
                                            </Button>
                                        )}
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}

                {pagination.last_page > 1 && (
                    <div className="flex items-center justify-between text-xs">
                        <span className="text-muted-foreground">
                            Page {pagination.current_page} of {pagination.last_page} ({pagination.total} jobs)
                        </span>
                        <div className="flex gap-2">
                            {pagination.prev_url && (
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={pagination.prev_url}>Previous</Link>
                                </Button>
                            )}
                            {pagination.next_url && (
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={pagination.next_url}>Next</Link>
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
