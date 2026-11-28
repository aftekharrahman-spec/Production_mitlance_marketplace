import { PaginationBar } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type ContestPagination, bidStatusClass, contestStatusClass } from '@/types/contest';
import { formatMoneyCents } from '@/types/job';
import { Head, Link, router } from '@inertiajs/react';
import { Coins, Crown, Sparkles, Trophy, Zap } from 'lucide-react';
import { useState } from 'react';

interface SellerBidRow {
    id: number;
    bidcoins_spent: number;
    boost_count: number;
    delivery_days: number;
    application_score: number;
    buyer_rating: number | null;
    status: string;
    status_label: string;
    bid_rank: number | null;
    application_rank: number | null;
    is_top_bid: boolean;
    is_top_application: boolean;
    can_boost: boolean;
    can_withdraw: boolean;
    created_at: string | null;
    contest: {
        id: number;
        contest_number: string;
        title: string;
        slug: string;
        prize_cents: number;
        highest_bidcoins: number;
        bids_count: number;
        status: string;
        status_label: string;
        category_name: string;
        ends_at: string;
    };
}

interface Props {
    bidcoinBalance: number;
    bids: SellerBidRow[];
    stats: {
        total_bids: number;
        active_bids: number;
        wins: number;
        total_bidcoins_spent: number;
    };
    pagination: ContestPagination;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'My Contest Bids', href: '/seller/contests' }];

export default function SellerContestsPage({ bidcoinBalance, bids, stats, pagination }: Props) {
    const [boostInputs, setBoostInputs] = useState<Record<number, string>>({});

    const handleBoost = (contestId: number, bidId: number) => {
        const extra = Number(boostInputs[bidId] ?? '5') || 5;
        router.post(route('contests.bids.boost', [contestId, bidId]), { extra_bidcoins: extra }, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="My Contest Bids" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">My Contest Bids</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Monitor your Bidcoin rank, boost bids to take #1 Top Bid, and track awarded prizes.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button asChild variant="outline">
                            <Link href={route('seller.bidcoins.index')}>
                                <Coins className="size-4 text-amber-500" />
                                {bidcoinBalance} Bidcoins
                            </Link>
                        </Button>
                        <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                            <Link href={route('contests.index')}>
                                <Trophy className="size-4" />
                                Explore Contests
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-3 sm:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Total Bids</p>
                            <p className="font-display mt-1 text-2xl font-bold">{stats.total_bids}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Active Entries</p>
                            <p className="font-display mt-1 text-2xl font-bold">{stats.active_bids}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Contests Won</p>
                            <p className="font-display mt-1 text-2xl font-bold text-emerald-600 dark:text-emerald-400">{stats.wins}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Bidcoins Staked</p>
                            <p className="font-display mt-1 text-2xl font-bold text-amber-600 dark:text-amber-400">{stats.total_bidcoins_spent} BC</p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">Your Entries</CardTitle>
                        <CardDescription>Live ranking against competing sellers across all contests you entered.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {bids.length > 0 ? (
                            <div className="space-y-3">
                                {bids.map((row) => (
                                    <div key={row.id} className="flex flex-col justify-between gap-4 rounded-xl border p-4 lg:flex-row lg:items-center">
                                        <div className="space-y-1.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge variant="outline" className={bidStatusClass(row.status)}>
                                                    {row.status_label}
                                                </Badge>
                                                <Badge variant="outline" className={contestStatusClass(row.contest.status)}>
                                                    {row.contest.status_label}
                                                </Badge>
                                                {row.is_top_bid && (
                                                    <Badge className="bg-amber-500 text-white">
                                                        <Crown className="mr-1 size-3" />
                                                        #1 Top Bid
                                                    </Badge>
                                                )}
                                                {row.is_top_application && (
                                                    <Badge className="bg-indigo-600 text-white">
                                                        <Sparkles className="mr-1 size-3" />
                                                        Top Application
                                                    </Badge>
                                                )}
                                            </div>

                                            <Link href={route('contests.show', row.contest.slug)} className="font-semibold hover:underline">
                                                {row.contest.title}
                                            </Link>

                                            <p className="text-muted-foreground text-xs">
                                                {row.contest.contest_number} · Prize {formatMoneyCents(row.contest.prize_cents)} · Your Stake:{' '}
                                                <strong className="text-foreground">{row.bidcoins_spent} BC</strong> (Highest:{' '}
                                                {row.contest.highest_bidcoins} BC) · Rank:{' '}
                                                {row.bid_rank ? `#${row.bid_rank}` : '—'} · App Score: {row.application_score}/100
                                            </p>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2">
                                            {row.can_boost && (
                                                <div className="flex items-center gap-1.5">
                                                    <Input
                                                        type="number"
                                                        min={1}
                                                        className="h-8 w-20"
                                                        value={boostInputs[row.id] ?? '5'}
                                                        onChange={(e) => setBoostInputs((prev) => ({ ...prev, [row.id]: e.target.value }))}
                                                    />
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        className="bg-amber-500 hover:bg-amber-600 text-white"
                                                        onClick={() => handleBoost(row.contest.id, row.id)}
                                                    >
                                                        <Zap className="size-3.5" />
                                                        Boost
                                                    </Button>
                                                </div>
                                            )}
                                            <Button asChild size="sm" variant="outline">
                                                <Link href={route('contests.show', row.contest.slug)}>Open Contest</Link>
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-muted-foreground py-8 text-center text-sm">
                                You have not entered any contests yet. Browse live contests and stake Bidcoins to compete!
                            </p>
                        )}
                        <PaginationBar pagination={pagination} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
