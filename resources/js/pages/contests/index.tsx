import { PaginationBar } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import PublicLayout from '@/layouts/public-layout';
import { type SharedData } from '@/types';
import { type ContestCardItem, type ContestCategoryRef, type ContestPagination, contestStatusClass } from '@/types/contest';
import { formatMoneyCents } from '@/types/job';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Clock, Coins, Crown, Flame, Plus, Search, ShieldCheck, Trophy, Users } from 'lucide-react';
import { useState } from 'react';

interface Props {
    contests: ContestCardItem[];
    pagination: ContestPagination;
    categories: ContestCategoryRef[];
    filters: {
        q: string;
        category: string;
        status: string;
        sort: string;
    };
    stats: {
        open_contests: number;
        total_prize_pool_cents: number;
        total_bids: number;
        viewer_bidcoin_balance: number;
    };
}

export default function PublicContestsIndex({ contests, pagination, categories, filters, stats }: Props) {
    const { auth } = usePage<SharedData>().props;
    const [q, setQ] = useState(filters.q);

    const applyFilter = (patch: Partial<Props['filters']>) => {
        router.get(
            route('contests.index'),
            {
                q: patch.q ?? q,
                category: patch.category ?? filters.category,
                status: patch.status ?? filters.status,
                sort: patch.sort ?? filters.sort,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <PublicLayout>
            <Head title="Project Contests & Bidcoin Arena" />

            <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                {/* Editorial Header */}
                <div className="border-border/80 mb-8 flex flex-col justify-between gap-6 border-b pb-8 lg:flex-row lg:items-end">
                    <div className="max-w-2xl space-y-2">
                        <div className="inline-flex items-center gap-2 rounded-full border border-amber-500/30 bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-700 dark:text-amber-300">
                            <Trophy className="size-3.5" />
                            Project Contests · Bidcoin Arena
                        </div>
                        <h1 className="font-display text-3xl font-bold tracking-tight sm:text-4xl">
                            Compete on high-value project contests with Bidcoins
                        </h1>
                        <p className="text-muted-foreground text-sm sm:text-base">
                            Buyers launch fixed-prize project contests. Sellers stake Bidcoins to enter and climb to the #1 Top Bid spotlight —
                            transparent, escrow-protected, and merit-ranked.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        {auth?.user && !auth.user.is_staff && (
                            <>
                                {auth.user.is_seller && (
                                    <Button asChild variant="outline">
                                        <Link href={route('seller.bidcoins.index')}>
                                            <Coins className="size-4 text-amber-500" />
                                            {stats.viewer_bidcoin_balance} Bidcoins
                                        </Link>
                                    </Button>
                                )}
                                <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                    <Link href={route('contests.create')}>
                                        <Plus className="size-4" />
                                        Launch a Contest
                                    </Link>
                                </Button>
                            </>
                        )}
                        {!auth?.user && (
                            <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                <Link href={route('register')}>
                                    Join &amp; Compete
                                    <ArrowRight className="size-4" />
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {/* Live Arena KPIs */}
                <div className="mb-6 grid gap-3 sm:grid-cols-3">
                    <Card>
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium uppercase">Open Contests</p>
                                <p className="font-display mt-0.5 text-2xl font-bold">{stats.open_contests}</p>
                            </div>
                            <Trophy className="size-5 text-emerald-500" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium uppercase">Active Prize Pools</p>
                                <p className="font-display mt-0.5 text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                                    {formatMoneyCents(stats.total_prize_pool_cents)}
                                </p>
                            </div>
                            <ShieldCheck className="size-5 text-emerald-500" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium uppercase">Active Bid Applications</p>
                                <p className="font-display mt-0.5 text-2xl font-bold">{stats.total_bids}</p>
                            </div>
                            <Flame className="size-5 text-amber-500" />
                        </CardContent>
                    </Card>
                </div>

                {/* Filter Bar */}
                <div className="mb-6 flex flex-col gap-3 rounded-xl border p-4 md:flex-row md:items-center">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilter({ q });
                        }}
                        className="relative flex-1"
                    >
                        <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Search contests by title, brief, or contest #..."
                            className="pl-9"
                        />
                    </form>

                    <select
                        value={filters.category}
                        onChange={(e) => applyFilter({ category: e.target.value })}
                        className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                    >
                        <option value="">All Categories</option>
                        {categories.map((cat) => (
                            <option key={cat.id} value={cat.slug}>
                                {cat.name}
                            </option>
                        ))}
                    </select>

                    <select
                        value={filters.status}
                        onChange={(e) => applyFilter({ status: e.target.value })}
                        className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                    >
                        <option value="open">Open for Bids</option>
                        <option value="judging">Judging</option>
                        <option value="awarded">Awarded</option>
                        <option value="all">All Public</option>
                    </select>

                    <select
                        value={filters.sort}
                        onChange={(e) => applyFilter({ sort: e.target.value })}
                        className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                    >
                        <option value="competitive">Most Competitive (Top Bid)</option>
                        <option value="highest_prize">Highest Prize</option>
                        <option value="ending_soon">Ending Soon</option>
                        <option value="newest">Newest</option>
                    </select>
                </div>

                {/* Contest List */}
                {contests.length > 0 ? (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {contests.map((contest) => (
                            <Card key={contest.id} className={contest.is_featured ? 'border-amber-500/40' : ''}>
                                <CardHeader className="space-y-3 pb-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <Badge variant="outline" className={contestStatusClass(contest.status)}>
                                                {contest.status_label}
                                            </Badge>
                                            <Badge variant="secondary">{contest.category.name}</Badge>
                                            {contest.is_guaranteed && (
                                                <Badge variant="outline" className="border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400">
                                                    <ShieldCheck className="mr-1 size-3" />
                                                    Guaranteed Prize
                                                </Badge>
                                            )}
                                            {contest.is_featured && (
                                                <Badge className="bg-amber-500 text-white">Featured</Badge>
                                            )}
                                        </div>
                                        <span className="font-display text-lg font-extrabold text-emerald-600 dark:text-emerald-400">
                                            {formatMoneyCents(contest.prize_cents)}
                                        </span>
                                    </div>

                                    <div>
                                        <CardTitle className="text-lg leading-snug">
                                            <Link href={route('contests.show', contest.slug)} className="hover:text-brand-600 transition-colors">
                                                {contest.title}
                                            </Link>
                                        </CardTitle>
                                        <CardDescription className="mt-1.5 line-clamp-2 text-xs leading-relaxed">
                                            {contest.excerpt}
                                        </CardDescription>
                                    </div>
                                </CardHeader>

                                <CardContent className="space-y-4">
                                    {contest.skills.length > 0 && (
                                        <div className="flex flex-wrap gap-1.5">
                                            {contest.skills.slice(0, 5).map((skill) => (
                                                <span key={skill.id} className="bg-muted text-muted-foreground rounded-md px-2 py-0.5 text-xs">
                                                    {skill.name}
                                                </span>
                                            ))}
                                        </div>
                                    )}

                                    <div className="bg-muted/40 grid grid-cols-3 gap-2 rounded-lg border p-3 text-xs">
                                        <div>
                                            <span className="text-muted-foreground block">Top Bid</span>
                                            <span className="mt-0.5 inline-flex items-center gap-1 font-semibold text-amber-600 dark:text-amber-400">
                                                <Crown className="size-3.5" />
                                                {contest.highest_bidcoins > 0 ? `${contest.highest_bidcoins} BC` : `Min ${contest.min_bidcoins} BC`}
                                            </span>
                                        </div>
                                        <div>
                                            <span className="text-muted-foreground block">Applications</span>
                                            <span className="mt-0.5 inline-flex items-center gap-1 font-semibold">
                                                <Users className="size-3.5" />
                                                {contest.bids_count} bids ({contest.total_bidcoins_staked} BC)
                                            </span>
                                        </div>
                                        <div>
                                            <span className="text-muted-foreground block">Closes</span>
                                            <span className="mt-0.5 inline-flex items-center gap-1 font-semibold">
                                                <Clock className="size-3.5" />
                                                {new Date(contest.ends_at).toLocaleDateString()}
                                            </span>
                                        </div>
                                    </div>

                                    <div className="flex items-center justify-between pt-1">
                                        <span className="text-muted-foreground text-xs">
                                            {contest.contest_number} · by <strong className="text-foreground">{contest.buyer.name}</strong>
                                        </span>
                                        <Button asChild size="sm" variant="outline">
                                            <Link href={route('contests.show', contest.slug)}>
                                                View Leaderboard &amp; Bid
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
                            <p className="font-medium">No contests match your current filters.</p>
                            <p className="text-muted-foreground mt-1 text-sm">Try resetting your search or browse all contest statuses.</p>
                        </CardContent>
                    </Card>
                )}

                <div className="mt-6">
                    <PaginationBar pagination={pagination} />
                </div>
            </div>
        </PublicLayout>
    );
}
