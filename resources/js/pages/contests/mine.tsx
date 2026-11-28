import { PaginationBar } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type ContestCardItem, type ContestPagination, contestStatusClass } from '@/types/contest';
import { formatMoneyCents } from '@/types/job';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Coins, Crown, Plus, ShieldCheck, Trophy, Users } from 'lucide-react';

interface Props {
    contests: ContestCardItem[];
    summary: {
        total_contests: number;
        open_contests: number;
        total_bids_received: number;
        total_bidcoins_attracted: number;
    };
    pagination: ContestPagination;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'My Contests', href: '/contests/mine' }];

export default function BuyerContestsMine({ contests, summary, pagination }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="My Launched Contests" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">My Project Contests</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Launch prize-backed project contests, compare Bidcoin bids, inspect Top Bid &amp; Top Application entries, and award winners.
                        </p>
                    </div>
                    <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                        <Link href={route('contests.create')}>
                            <Plus className="size-4" />
                            Launch New Contest
                        </Link>
                    </Button>
                </div>

                <div className="grid gap-3 sm:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Total Contests</p>
                            <p className="font-display mt-1 text-2xl font-bold">{summary.total_contests}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Active / Judging</p>
                            <p className="font-display mt-1 text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                                {summary.open_contests}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Seller Bids Received</p>
                            <p className="font-display mt-1 text-2xl font-bold">{summary.total_bids_received}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Total Bidcoins Staked</p>
                            <p className="font-display mt-1 text-2xl font-bold text-amber-600 dark:text-amber-400">
                                {summary.total_bidcoins_attracted} BC
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {contests.length > 0 ? (
                    <div className="grid gap-4">
                        {contests.map((contest) => (
                            <Card key={contest.id}>
                                <CardHeader className="pb-3">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Badge variant="outline" className={contestStatusClass(contest.status)}>
                                                {contest.status_label}
                                            </Badge>
                                            <Badge variant="secondary">{contest.category.name}</Badge>
                                            {contest.is_guaranteed && (
                                                <Badge variant="outline" className="border-emerald-500/30 text-emerald-700 dark:text-emerald-400">
                                                    <ShieldCheck className="mr-1 size-3" />
                                                    Guaranteed
                                                </Badge>
                                            )}
                                            <span className="text-muted-foreground text-xs">{contest.contest_number}</span>
                                        </div>
                                        <span className="font-display text-lg font-extrabold text-emerald-600 dark:text-emerald-400">
                                            {formatMoneyCents(contest.prize_cents)}
                                        </span>
                                    </div>
                                    <CardTitle className="mt-1 text-lg">{contest.title}</CardTitle>
                                    <CardDescription className="line-clamp-2 text-xs">{contest.excerpt}</CardDescription>
                                </CardHeader>
                                <CardContent className="flex flex-col justify-between gap-4 border-t pt-4 sm:flex-row sm:items-center">
                                    <div className="flex flex-wrap items-center gap-4 text-xs">
                                        <span className="inline-flex items-center gap-1 font-medium">
                                            <Users className="size-3.5" />
                                            {contest.bids_count} Bids
                                        </span>
                                        <span className="inline-flex items-center gap-1 font-semibold text-amber-600 dark:text-amber-400">
                                            <Crown className="size-3.5" />
                                            Top Bid: {contest.highest_bidcoins} BC
                                        </span>
                                        <span className="inline-flex items-center gap-1 font-medium">
                                            <Coins className="size-3.5 text-amber-500" />
                                            Total Staked: {contest.total_bidcoins_staked} BC
                                        </span>
                                        {contest.winner && (
                                            <span className="inline-flex items-center gap-1 font-semibold text-indigo-600 dark:text-indigo-400">
                                                <Trophy className="size-3.5" />
                                                Winner: @{contest.winner.username}
                                            </span>
                                        )}
                                    </div>
                                    <div className="flex gap-2">
                                        <Button asChild variant="outline" size="sm">
                                            <Link href={route('contests.show', contest.slug)}>Public View</Link>
                                        </Button>
                                        <Button asChild size="sm" className="bg-brand-600 hover:bg-brand-700 text-white">
                                            <Link href={route('contests.mine.show', contest.id)}>
                                                Manage Bids &amp; Dashboard
                                                <ArrowRight className="size-3.5" />
                                            </Link>
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                ) : (
                    <Card>
                        <CardContent className="py-12 text-center">
                            <Trophy className="text-muted-foreground mx-auto mb-3 size-8" />
                            <p className="font-semibold">You haven't launched a project contest yet.</p>
                            <p className="text-muted-foreground mt-1 text-sm">
                                Create a contest to attract top sellers competing with Bidcoins for your prize pool.
                            </p>
                            <Button asChild className="bg-brand-600 hover:bg-brand-700 mt-4 text-white">
                                <Link href={route('contests.create')}>
                                    <Plus className="size-4" />
                                    Launch First Contest
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                )}

                <PaginationBar pagination={pagination} />
            </div>
        </AppLayout>
    );
}
