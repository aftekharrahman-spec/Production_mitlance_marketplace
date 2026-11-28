import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type ContestBidItem, type ContestCardItem, bidStatusClass, contestStatusClass } from '@/types/contest';
import { formatMoneyCents } from '@/types/job';
import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Award,
    CheckCircle2,
    Coins,
    Crown,
    ExternalLink,
    ShieldCheck,
    Sparkles,
    Star,
    Trophy,
    XCircle,
} from 'lucide-react';

interface ManagedContest extends ContestCardItem {
    description: string;
    deliverables_summary: string | null;
    can_award: boolean;
    can_cancel: boolean;
    commission_percent: number;
}

interface Props {
    contest: ManagedContest;
    bids: ContestBidItem[];
    topBid: ContestBidItem | null;
    topApplication: ContestBidItem | null;
    filters: {
        sort: string;
        status: string;
    };
}

export default function BuyerContestManage({ contest, bids, topBid, topApplication, filters }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'My Contests', href: '/contests/mine' },
        { title: contest.contest_number, href: `/contests/mine/${contest.id}` },
    ];

    const applyFilter = (patch: Partial<Props['filters']>) => {
        router.get(
            route('contests.mine.show', contest.id),
            {
                sort: patch.sort ?? filters.sort,
                status: patch.status ?? filters.status,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const reviewBid = (bidId: number, payload: { status?: string; buyer_rating?: number }) => {
        router.post(route('contests.bids.review', [contest.id, bidId]), payload, { preserveScroll: true });
    };

    const awardWinner = (bid: ContestBidItem) => {
        if (!window.confirm(`Award ${formatMoneyCents(contest.prize_cents)} contest prize to ${bid.seller.name}?`)) {
            return;
        }
        router.post(route('contests.bids.award', [contest.id, bid.id]), {}, { preserveScroll: true });
    };

    const cancelContest = () => {
        if (!window.confirm('Cancel this contest and automatically refund Bidcoins to active bidders?')) {
            return;
        }
        router.post(route('contests.cancel', contest.id), {}, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title={`Manage Contest · ${contest.contest_number}`} />

            <div className="flex flex-1 flex-col gap-6 p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 lg:flex-row lg:items-start">
                    <div>
                        <Button asChild variant="ghost" size="sm" className="mb-2 -ml-2">
                            <Link href={route('contests.mine')}>
                                <ArrowLeft className="size-4" />
                                All My Contests
                            </Link>
                        </Button>
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline" className={contestStatusClass(contest.status)}>
                                {contest.status_label}
                            </Badge>
                            <Badge variant="secondary">{contest.category.name}</Badge>
                            {contest.is_guaranteed && (
                                <Badge variant="outline" className="border-emerald-500/30 text-emerald-700 dark:text-emerald-400">
                                    <ShieldCheck className="mr-1 size-3.5" />
                                    Guaranteed
                                </Badge>
                            )}
                            <span className="text-muted-foreground text-xs">{contest.contest_number}</span>
                        </div>
                        <h1 className="font-display mt-2 text-2xl font-bold tracking-tight">{contest.title}</h1>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            <Link href={route('contests.show', contest.slug)}>Public Contest Page</Link>
                        </Button>
                        {contest.can_cancel && (
                            <Button type="button" variant="destructive" size="sm" onClick={cancelContest}>
                                <XCircle className="size-4" />
                                Cancel &amp; Refund Bidcoins
                            </Button>
                        )}
                    </div>
                </div>

                {/* Economics KPI Strip */}
                <div className="grid gap-3 sm:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Prize Pool</p>
                            <p className="font-display mt-1 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                {formatMoneyCents(contest.prize_cents)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Total Applications</p>
                            <p className="font-display mt-1 text-2xl font-bold">{contest.bids_count}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Highest Bidcoin Stake</p>
                            <p className="font-display mt-1 text-2xl font-bold text-amber-600 dark:text-amber-400">
                                {contest.highest_bidcoins} BC
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Total Bidcoins Staked</p>
                            <p className="font-display mt-1 text-2xl font-bold">{contest.total_bidcoins_staked} BC</p>
                        </CardContent>
                    </Card>
                </div>

                {/* Top Bid & Top Application Spotlight Cards */}
                <div className="grid gap-4 md:grid-cols-2">
                    <Card className="border-amber-500/40 bg-amber-500/5">
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-base text-amber-700 dark:text-amber-300">
                                <span className="inline-flex items-center gap-1.5">
                                    <Crown className="size-4" />
                                    #1 Top Bid (Highest Bidcoins)
                                </span>
                                {topBid && <Badge className="bg-amber-500 text-white">{topBid.bidcoins_spent} Bidcoins</Badge>}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {topBid ? (
                                <div className="space-y-1">
                                    <p className="font-semibold">
                                        {topBid.seller.name}{' '}
                                        <span className="text-muted-foreground text-xs font-normal">@{topBid.seller.username}</span>
                                    </p>
                                    <p className="text-muted-foreground line-clamp-2 text-xs">{topBid.pitch}</p>
                                    <p className="text-xs font-medium">
                                        {topBid.seller.level} · Delivery {topBid.delivery_days}d · Score {topBid.application_score}/100
                                    </p>
                                </div>
                            ) : (
                                <p className="text-muted-foreground text-xs">Waiting for the first seller bid.</p>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="border-indigo-500/40 bg-indigo-500/5">
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-base text-indigo-700 dark:text-indigo-300">
                                <span className="inline-flex items-center gap-1.5">
                                    <Award className="size-4" />
                                    Top Application (Composite Score)
                                </span>
                                {topApplication && (
                                    <Badge className="bg-indigo-600 text-white">{topApplication.application_score} / 100</Badge>
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {topApplication ? (
                                <div className="space-y-1">
                                    <p className="font-semibold">
                                        {topApplication.seller.name}{' '}
                                        <span className="text-muted-foreground text-xs font-normal">@{topApplication.seller.username}</span>
                                    </p>
                                    <p className="text-muted-foreground line-clamp-2 text-xs">{topApplication.pitch}</p>
                                    <p className="text-xs font-medium">
                                        Staked {topApplication.bidcoins_spent} BC · ★ {topApplication.seller.rating_avg ?? '5.0'} · Delivery{' '}
                                        {topApplication.delivery_days}d
                                    </p>
                                </div>
                            ) : (
                                <p className="text-muted-foreground text-xs">Composite ranking appears once bids arrive.</p>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* Bid Leaderboard & Evaluation Controls */}
                <Card>
                    <CardHeader className="flex flex-col justify-between gap-3 md:flex-row md:items-center">
                        <div>
                            <CardTitle className="text-lg">Seller Bids &amp; Applications ({bids.length})</CardTitle>
                            <CardDescription>
                                Inspect exact Bidcoins staked by every seller, rate entries 1–5★, shortlist finalists, and award the winner.
                            </CardDescription>
                        </div>

                        <div className="flex flex-wrap gap-2">
                            <select
                                value={filters.sort}
                                onChange={(e) => applyFilter({ sort: e.target.value })}
                                className="border-input bg-background h-9 rounded-md border px-3 text-xs"
                            >
                                <option value="top_bid">Sort: Top Bid (Bidcoins)</option>
                                <option value="top_application">Sort: Top Application Score</option>
                                <option value="rating">Sort: My Star Rating</option>
                                <option value="fastest">Sort: Fastest Delivery</option>
                                <option value="newest">Sort: Newest</option>
                            </select>

                            <select
                                value={filters.status}
                                onChange={(e) => applyFilter({ status: e.target.value })}
                                className="border-input bg-background h-9 rounded-md border px-3 text-xs"
                            >
                                <option value="all">All Statuses</option>
                                <option value="submitted">Submitted</option>
                                <option value="shortlisted">Shortlisted</option>
                                <option value="winner">Winner</option>
                                <option value="declined">Not Selected</option>
                            </select>
                        </div>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        {bids.length > 0 ? (
                            bids.map((bid) => (
                                <div
                                    key={bid.id}
                                    className={`rounded-xl border p-5 ${
                                        bid.status === 'winner'
                                            ? 'border-amber-500/60 bg-amber-500/5'
                                            : bid.is_top_bid
                                              ? 'border-amber-500/35'
                                              : ''
                                    }`}
                                >
                                    <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                {bid.bid_rank && (
                                                    <span className="bg-muted rounded px-2 py-0.5 text-xs font-bold">Bid #{bid.bid_rank}</span>
                                                )}
                                                <Link
                                                    href={route('sellers.show', bid.seller.username ?? '')}
                                                    className="font-semibold hover:underline"
                                                >
                                                    {bid.seller.name}
                                                </Link>
                                                <Badge variant="outline" className={bidStatusClass(bid.status)}>
                                                    {bid.status_label}
                                                </Badge>
                                                {bid.is_top_bid && (
                                                    <Badge className="bg-amber-500 text-white">
                                                        <Crown className="mr-1 size-3" />
                                                        Top Bid
                                                    </Badge>
                                                )}
                                                {bid.is_top_application && (
                                                    <Badge className="bg-indigo-600 text-white">
                                                        <Sparkles className="mr-1 size-3" />
                                                        Top Application
                                                    </Badge>
                                                )}
                                            </div>
                                            <p className="text-muted-foreground text-xs">
                                                @{bid.seller.username} · {bid.seller.level} · ★ {bid.seller.rating_avg ?? '5.0'} (
                                                {bid.seller.reviews_count} reviews) · {bid.delivery_days} days delivery
                                                {bid.boost_count > 0 && ` · Boosted ×${bid.boost_count}`}
                                            </p>
                                        </div>

                                        <div className="flex items-center gap-4">
                                            <div className="text-right">
                                                <p className="font-display inline-flex items-center gap-1 text-xl font-extrabold text-amber-600 dark:text-amber-400">
                                                    <Coins className="size-4" />
                                                    {bid.bidcoins_spent} BC
                                                </p>
                                                <p className="text-muted-foreground text-xs">App Score: {bid.application_score}/100</p>
                                            </div>
                                        </div>
                                    </div>

                                    <div className="bg-muted mt-3 h-1.5 w-full overflow-hidden rounded-full">
                                        <div
                                            className="h-full rounded-full bg-amber-500"
                                            style={{ width: `${Math.max(8, bid.bid_share_percent)}%` }}
                                        />
                                    </div>

                                    <p className="mt-3 text-sm leading-relaxed whitespace-pre-line">{bid.pitch}</p>

                                    {bid.deliverable_highlights && (
                                        <p className="text-muted-foreground mt-2 text-xs">
                                            <strong className="text-foreground">Deliverables:</strong> {bid.deliverable_highlights}
                                        </p>
                                    )}

                                    <div className="mt-4 flex flex-col justify-between gap-3 border-t pt-4 md:flex-row md:items-center">
                                        <div className="flex flex-wrap items-center gap-3">
                                            {bid.portfolio_url && (
                                                <a
                                                    href={bid.portfolio_url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="text-brand-600 inline-flex items-center gap-1 text-xs font-medium hover:underline"
                                                >
                                                    Portfolio / Demo
                                                    <ExternalLink className="size-3.5" />
                                                </a>
                                            )}

                                            {contest.can_award && (bid.status === 'submitted' || bid.status === 'shortlisted') && (
                                                <div className="flex items-center gap-1">
                                                    <span className="text-muted-foreground mr-1 text-xs">Rate:</span>
                                                    {[1, 2, 3, 4, 5].map((star) => (
                                                        <button
                                                            key={star}
                                                            type="button"
                                                            aria-label={`Rate ${star} stars`}
                                                            onClick={() => reviewBid(bid.id, { buyer_rating: star })}
                                                            className={`rounded p-0.5 transition-colors ${
                                                                (bid.buyer_rating ?? 0) >= star
                                                                    ? 'text-amber-500'
                                                                    : 'text-muted-foreground/40 hover:text-amber-400'
                                                            }`}
                                                        >
                                                            <Star className="size-4 fill-current" />
                                                        </button>
                                                    ))}
                                                </div>
                                            )}
                                        </div>

                                        {contest.can_award && (bid.status === 'submitted' || bid.status === 'shortlisted') && (
                                            <div className="flex flex-wrap gap-2">
                                                {bid.status !== 'shortlisted' ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => reviewBid(bid.id, { status: 'shortlisted' })}
                                                    >
                                                        Shortlist
                                                    </Button>
                                                ) : (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => reviewBid(bid.id, { status: 'submitted' })}
                                                    >
                                                        Unshortlist
                                                    </Button>
                                                )}
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    className="text-rose-600"
                                                    onClick={() => reviewBid(bid.id, { status: 'declined' })}
                                                >
                                                    Decline
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    className="bg-emerald-600 hover:bg-emerald-700 text-white"
                                                    onClick={() => awardWinner(bid)}
                                                >
                                                    <CheckCircle2 className="size-4" />
                                                    Award Winner ({formatMoneyCents(contest.prize_cents)})
                                                </Button>
                                            </div>
                                        )}

                                        {bid.status === 'winner' && (
                                            <Badge className="bg-emerald-600 text-white">
                                                <Trophy className="mr-1 size-3.5" />
                                                Awarded Winner
                                            </Badge>
                                        )}
                                    </div>
                                </div>
                            ))
                        ) : (
                            <p className="text-muted-foreground py-8 text-center text-sm">No bids match the selected filter.</p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
