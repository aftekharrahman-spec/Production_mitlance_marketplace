import { PaginationBar } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Panel } from '@/types';
import { type ContestCardItem, type ContestPagination, contestStatusClass } from '@/types/contest';
import { formatMoneyCents } from '@/types/job';
import { Head, Link, router } from '@inertiajs/react';
import { Coins, Crown, Eye, Search, ShieldCheck, Sparkles, Trophy, XCircle } from 'lucide-react';
import { useState } from 'react';

interface Props {
    panel: Panel;
    canModerate: boolean;
    canManageBidcoins: boolean;
    filters: {
        status: string;
        q: string;
    };
    counts: {
        all: number;
        open: number;
        judging: number;
        awarded: number;
        closed: number;
        cancelled: number;
    };
    kpis: {
        total_prize_cents: number;
        total_bidcoins_staked: number;
        total_bids: number;
        awarded_contests: number;
    };
    contests: ContestCardItem[];
    pagination: ContestPagination;
}

export default function AdminContestsIndex({
    panel,
    canModerate,
    canManageBidcoins,
    filters,
    counts,
    kpis,
    contests,
    pagination,
}: Props) {
    const [q, setQ] = useState(filters.q);
    const listRoute = panel === 'support' ? 'support.contests.index' : 'admin.contests.index';
    const showRoute = panel === 'support' ? 'support.contests.show' : 'admin.contests.show';

    const breadcrumbs: BreadcrumbItem[] = [
        { title: panel === 'support' ? 'Support Desk' : 'Admin', href: panel === 'support' ? '/support' : '/admin' },
        { title: 'Contests', href: panel === 'support' ? '/support/contests' : '/admin/contests' },
    ];

    const applyFilter = (patch: Partial<Props['filters']>) => {
        router.get(
            route(listRoute),
            {
                status: patch.status ?? filters.status,
                q: patch.q ?? q,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const moderateContest = (contestId: number, action: string) => {
        if ((action === 'cancel' || action === 'close') && !window.confirm(`Confirm moderation action "${action}" on this contest?`)) {
            return;
        }
        router.post(
            route('admin.contests.moderate', contestId),
            { action },
            { preserveScroll: true },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel={panel}>
            <Head title="Contest Oversight & Governance" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">
                            {panel === 'support' ? 'Contests Inspector (Read-Only)' : 'Contests Oversight & Moderation'}
                        </h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Full visibility into every buyer contest, Bidcoin stakes, Top Bid leaders, awarded winners, and moderation actions.
                        </p>
                    </div>
                    {panel === 'admin' && (
                        <Button asChild variant="outline">
                            <Link href={route('admin.bidcoins.index')}>
                                <Coins className="size-4 text-amber-500" />
                                {canManageBidcoins ? 'Super Admin Bidcoin Economy' : 'View Bidcoin Ledger'}
                            </Link>
                        </Button>
                    )}
                </div>

                {/* Global KPIs */}
                <div className="grid gap-3 sm:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Total Prize Volume</p>
                            <p className="font-display mt-1 text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                                {formatMoneyCents(kpis.total_prize_cents)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Bidcoins Staked</p>
                            <p className="font-display mt-1 text-2xl font-bold text-amber-600 dark:text-amber-400">
                                {kpis.total_bidcoins_staked} BC
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Total Bids Placed</p>
                            <p className="font-display mt-1 text-2xl font-bold">{kpis.total_bids}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Awarded Contests</p>
                            <p className="font-display mt-1 text-2xl font-bold text-indigo-600 dark:text-indigo-400">
                                {kpis.awarded_contests}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Status tabs + Search */}
                <div className="flex flex-col justify-between gap-3 md:flex-row md:items-center">
                    <div className="flex flex-wrap gap-1.5">
                        {(
                            [
                                ['all', `All (${counts.all})`],
                                ['open', `Open (${counts.open})`],
                                ['judging', `Judging (${counts.judging})`],
                                ['awarded', `Awarded (${counts.awarded})`],
                                ['closed', `Closed (${counts.closed})`],
                                ['cancelled', `Cancelled (${counts.cancelled})`],
                            ] as const
                        ).map(([key, label]) => (
                            <Button
                                key={key}
                                type="button"
                                size="sm"
                                variant={filters.status === key ? 'default' : 'outline'}
                                onClick={() => applyFilter({ status: key })}
                            >
                                {label}
                            </Button>
                        ))}
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilter({ q });
                        }}
                        className="relative w-full md:w-72"
                    >
                        <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search contest # or title..." className="pl-9" />
                    </form>
                </div>

                {/* Contests Table */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">Platform Contests</CardTitle>
                        <CardDescription>Click Inspect to audit every bid, Top Bid stake, buyer rating, and seller details.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {contests.length > 0 ? (
                            <div className="divide-y rounded-lg border">
                                {contests.map((contest) => (
                                    <div key={contest.id} className="flex flex-col justify-between gap-4 p-4 lg:flex-row lg:items-center">
                                        <div className="space-y-1.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge variant="outline" className={contestStatusClass(contest.status)}>
                                                    {contest.status_label}
                                                </Badge>
                                                <Badge variant="secondary">{contest.category.name}</Badge>
                                                {contest.is_featured && (
                                                    <Badge className="bg-amber-500 text-white">
                                                        <Sparkles className="mr-1 size-3" />
                                                        Featured
                                                    </Badge>
                                                )}
                                                {contest.is_guaranteed && (
                                                    <Badge variant="outline" className="border-emerald-500/30 text-emerald-700 dark:text-emerald-400">
                                                        <ShieldCheck className="mr-1 size-3" />
                                                        Guaranteed
                                                    </Badge>
                                                )}
                                                <span className="text-muted-foreground font-mono text-xs">{contest.contest_number}</span>
                                            </div>

                                            <Link href={route(showRoute, contest.id)} className="font-semibold hover:underline">
                                                {contest.title}
                                            </Link>

                                            <p className="text-muted-foreground text-xs">
                                                Buyer: <strong className="text-foreground">{contest.buyer.name}</strong> ({contest.buyer_email}) ·
                                                Prize: <strong className="text-emerald-600 dark:text-emerald-400">{formatMoneyCents(contest.prize_cents)}</strong> ·
                                                Bids: <strong>{contest.bids_count}</strong> · Top Bid:{' '}
                                                <strong className="text-amber-600 dark:text-amber-400">
                                                    <Crown className="mr-0.5 inline size-3" />
                                                    {contest.highest_bidcoins} BC
                                                </strong>{' '}
                                                ({contest.total_bidcoins_staked} BC total)
                                                {contest.winner && ` · Winner: @${contest.winner.username}`}
                                            </p>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2">
                                            <Button asChild size="sm" variant="outline">
                                                <Link href={route(showRoute, contest.id)}>
                                                    <Eye className="size-3.5" />
                                                    Inspect Details
                                                </Link>
                                            </Button>
                                            {canModerate && panel === 'admin' && (
                                                <>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => moderateContest(contest.id, contest.is_featured ? 'unfeature' : 'feature')}
                                                    >
                                                        {contest.is_featured ? 'Unfeature' : 'Feature'}
                                                    </Button>
                                                    {contest.status !== 'awarded' && contest.status !== 'cancelled' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="destructive"
                                                            onClick={() => moderateContest(contest.id, 'cancel')}
                                                        >
                                                            <XCircle className="size-3.5" />
                                                            Cancel &amp; Refund
                                                        </Button>
                                                    )}
                                                    {(contest.status === 'closed' || contest.status === 'cancelled') && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="secondary"
                                                            onClick={() => moderateContest(contest.id, 'reopen')}
                                                        >
                                                            Reopen
                                                        </Button>
                                                    )}
                                                </>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="py-10 text-center">
                                <Trophy className="text-muted-foreground mx-auto mb-2 size-7" />
                                <p className="text-muted-foreground text-sm">No contests found for this filter.</p>
                            </div>
                        )}
                        <PaginationBar pagination={pagination} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
