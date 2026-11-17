import { PaginationBar, WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { formatJobBudget, type JobCardItem, type PaginationMeta } from '@/types/job';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Briefcase, ExternalLink, Lock, Plus, Users } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'My Jobs', href: '/jobs/mine' }];

export default function BuyerJobsMine({ jobs, pagination }: { jobs: JobCardItem[]; pagination: PaginationMeta }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="My Posted Jobs" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">My Job Postings</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Review incoming freelancer proposals, invite specific talent, and convert bids into contracts.
                        </p>
                    </div>

                    <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                        <Link href={route('jobs.create')}>
                            <Plus className="size-4" />
                            Post a New Job
                        </Link>
                    </Button>
                </div>

                {jobs.length > 0 ? (
                    <div className="space-y-4">
                        {jobs.map((job) => (
                            <Card key={job.id} className="hover:border-brand-500/40 transition-colors">
                                <CardContent className="flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                                    <div className="min-w-0 space-y-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <WorkflowStatusBadge status={job.status} label={job.status_label} />
                                            <Badge variant="secondary">{job.contract_type_label}</Badge>
                                            {job.visibility === 'invite_only' && (
                                                <Badge variant="outline" className="gap-1">
                                                    <Lock className="size-3" />
                                                    Invite Only
                                                </Badge>
                                            )}
                                            <span className="text-muted-foreground text-xs">{job.category.name}</span>
                                        </div>

                                        <Link href={route('jobs.mine.show', job.id)} className="block truncate">
                                            <h2 className="font-display hover:text-brand-600 dark:hover:text-brand-400 truncate text-lg font-bold transition-colors">
                                                {job.title}
                                            </h2>
                                        </Link>

                                        <div className="text-muted-foreground flex flex-wrap items-center gap-4 text-xs">
                                            <span className="font-semibold text-emerald-600 dark:text-emerald-400">{formatJobBudget(job)}</span>
                                            <span className="inline-flex items-center gap-1">
                                                <Users className="size-3.5" />
                                                {job.proposals_count} proposals
                                            </span>
                                            <span>{job.duration_label}</span>
                                        </div>
                                    </div>

                                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                                        <Button variant="outline" size="sm" asChild>
                                            <Link href={route('jobs.show', job.slug)}>
                                                <ExternalLink className="size-3.5" />
                                                Public Brief
                                            </Link>
                                        </Button>
                                        <Button size="sm" asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                            <Link href={route('jobs.mine.show', job.id)}>
                                                Manage Proposals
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
                        <Briefcase className="text-muted-foreground/60 mx-auto mb-3 size-10" />
                        <p className="font-semibold">You haven&apos;t posted any jobs yet</p>
                        <p className="text-muted-foreground mx-auto mt-1 max-w-md text-sm">
                            Create a fixed-price or hourly project brief to invite vetted freelancers to submit milestone proposals.
                        </p>
                        <Button asChild className="bg-brand-600 hover:bg-brand-700 mt-4 text-white">
                            <Link href={route('jobs.create')}>
                                <Plus className="size-4" />
                                Post Your First Job
                            </Link>
                        </Button>
                    </Card>
                )}

                <PaginationBar pagination={pagination} />
            </div>
        </AppLayout>
    );
}
