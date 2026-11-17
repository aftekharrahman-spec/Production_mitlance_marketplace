import { PaginationBar, WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { formatMoneyCents, type ContractSummary, type PaginationMeta } from '@/types/job';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, Briefcase } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Contracts', href: '/contracts' }];

export default function ContractsIndex({
    roleFilter,
    contracts,
    pagination,
}: {
    roleFilter: string;
    contracts: ContractSummary[];
    pagination: PaginationMeta;
}) {
    const getInitials = useInitials();

    const setRole = (role: string) => {
        router.get(route('contracts.index'), role === 'all' ? {} : { role }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Active & Past Contracts" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Contracts Workspace</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Manage fixed-price milestone escrow and weekly hourly timesheets across your hired projects.
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        {[
                            { key: 'all', label: 'All' },
                            { key: 'buying', label: 'Hired as Buyer' },
                            { key: 'selling', label: 'Working as Seller' },
                        ].map((tab) => (
                            <Button
                                key={tab.key}
                                type="button"
                                size="sm"
                                variant={roleFilter === tab.key ? 'default' : 'outline'}
                                onClick={() => setRole(tab.key)}
                            >
                                {tab.label}
                            </Button>
                        ))}
                    </div>
                </div>

                {contracts.length > 0 ? (
                    <div className="space-y-4">
                        {contracts.map((contract) => (
                            <Card key={contract.id} className="hover:border-brand-500/40 transition-colors">
                                <CardContent className="flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                                    <div className="flex min-w-0 items-center gap-3.5">
                                        <Avatar className="size-10 shrink-0">
                                            <AvatarImage src={contract.counterparty.avatar} alt={contract.counterparty.name} />
                                            <AvatarFallback>{getInitials(contract.counterparty.name)}</AvatarFallback>
                                        </Avatar>
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                                <span className="text-muted-foreground font-mono">{contract.contract_number}</span>
                                                <WorkflowStatusBadge status={contract.status} label={contract.status_label} />
                                                <Badge variant="secondary">{contract.contract_type_label}</Badge>
                                                <Badge variant="outline">{contract.is_buyer ? 'Client' : 'Freelancer'}</Badge>
                                            </div>
                                            <Link href={route('contracts.show', contract.id)} className="block truncate">
                                                <h2 className="font-display hover:text-brand-600 dark:hover:text-brand-400 truncate text-lg font-bold transition-colors">
                                                    {contract.title}
                                                </h2>
                                            </Link>
                                            <p className="text-muted-foreground text-xs">
                                                With {contract.counterparty.name} ·{' '}
                                                {contract.contract_type === 'fixed'
                                                    ? `${contract.approved_milestones_count}/${contract.milestones_count} milestones approved`
                                                    : `Up to ${contract.weekly_hour_limit ?? 40} hrs/week`}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex shrink-0 items-center gap-4">
                                        <div className="text-right">
                                            <p className="font-display text-lg font-extrabold text-emerald-600 dark:text-emerald-400">
                                                {formatMoneyCents(contract.agreed_amount_cents)}
                                                {contract.contract_type === 'hourly' ? '/hr' : ''}
                                            </p>
                                        </div>
                                        <Button size="sm" asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                            <Link href={route('contracts.show', contract.id)}>
                                                Workspace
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
                        <p className="font-semibold">No contracts yet</p>
                        <p className="text-muted-foreground mx-auto mt-1 max-w-md text-sm">
                            Contracts appear automatically as soon as a buyer hires a proposal on a project brief.
                        </p>
                        <div className="mt-4 flex justify-center gap-2">
                            <Button variant="outline" asChild>
                                <Link href={route('jobs.index')}>Browse Jobs</Link>
                            </Button>
                            <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                <Link href={route('jobs.create')}>Post a Job</Link>
                            </Button>
                        </div>
                    </Card>
                )}

                <PaginationBar pagination={pagination} />
            </div>
        </AppLayout>
    );
}
