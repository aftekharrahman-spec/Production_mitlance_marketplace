import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import PublicLayout from '@/layouts/public-layout';
import { type SharedData } from '@/types';
import { type ContestBidItem, type ContestCardItem, bidStatusClass, contestStatusClass } from '@/types/contest';
import { formatMoneyCents } from '@/types/job';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Award,
    Clock,
    Coins,
    Crown,
    ExternalLink,
    Flame,
    ShieldCheck,
    Sparkles,
    Star,
    Trophy,
    Zap,
} from 'lucide-react';
import { useState } from 'react';

interface ContestDetailPayload extends ContestCardItem {
    description: string;
    deliverables_summary: string | null;
    is_owner: boolean;
    can_bid: boolean;
    recommended_top_bid: number;
}

interface Props {
    contest: ContestDetailPayload;
    leaderboard: ContestBidItem[];
    topBid: ContestBidItem | null;
    topApplication: ContestBidItem | null;
    viewerBid: Partial<ContestBidItem> | null;
    viewerBidcoinBalance: number;
    refundPercentOnWithdraw: number;
    sort: string;
}

export default function ContestShowPage({
    contest,
    leaderboard,
    topBid,
    topApplication,
    viewerBid,
    viewerBidcoinBalance,
    refundPercentOnWithdraw,
    sort,
}: Props) {
    const { auth } = usePage<SharedData>().props;
    const [extraBoost, setExtraBoost] = useState('5');

    const bidForm = useForm({
        bidcoins: String(Math.max(contest.min_bidcoins, contest.recommended_top_bid)),
        delivery_days: '5',
        proposed_price_dollars: '',
        pitch: '',
        deliverable_highlights: '',
        portfolio_url: '',
    });

    const submitBid = (e: React.FormEvent) => {
        e.preventDefault();
        bidForm.post(route('contests.bids.store', contest.id), {
            preserveScroll: true,
        });
    };

    const handleBoost = (bidId: number) => {
        router.post(
            route('contests.bids.boost', [contest.id, bidId]),
            { extra_bidcoins: Number(extraBoost) || 1 },
            { preserveScroll: true },
        );
    };

    const handleWithdraw = (bidId: number) => {
        router.post(route('contests.bids.withdraw', [contest.id, bidId]), {}, { preserveScroll: true });
    };

    const changeSort = (nextSort: string) => {
        router.get(route('contests.show', contest.slug), { sort: nextSort }, { preserveState: true, preserveScroll: true });
    };

    return (
        <PublicLayout>
            <Head title={`${contest.title} · Contest`} />

            <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                    <Button asChild variant="ghost" size="sm">
                        <Link href={route('contests.index')}>
                            <ArrowLeft className="size-4" />
                            All Contests
                        </Link>
                    </Button>

                    {contest.is_owner && (
                        <Button asChild size="sm" className="bg-brand-600 hover:bg-brand-700 text-white">
                            <Link href={route('contests.mine.show', contest.id)}>
                                <Trophy className="size-4" />
                                Open Buyer Contest Dashboard
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    {/* Left 2 Columns: Brief + Live Leaderboard */}
                    <div className="space-y-6 lg:col-span-2">
                        <Card>
                            <CardHeader className="space-y-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="outline" className={contestStatusClass(contest.status)}>
                                        {contest.status_label}
                                    </Badge>
                                    <Badge variant="secondary">{contest.category.name}</Badge>
                                    {contest.subcategory && <Badge variant="outline">{contest.subcategory.name}</Badge>}
                                    {contest.is_guaranteed && (
                                        <Badge variant="outline" className="border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400">
                                            <ShieldCheck className="mr-1 size-3.5" />
                                            Guaranteed Escrow Prize
                                        </Badge>
                                    )}
                                </div>

                                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                                    <div>
                                        <CardTitle className="font-display text-2xl font-bold">{contest.title}</CardTitle>
                                        <CardDescription className="mt-1">
                                            {contest.contest_number} · Launched by {contest.buyer.name} · Closes{' '}
                                            {new Date(contest.ends_at).toLocaleString()}
                                        </CardDescription>
                                    </div>
                                    <div className="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-2.5 text-right">
                                        <p className="text-[11px] font-semibold tracking-wider text-emerald-700 uppercase dark:text-emerald-400">
                                            Contest Prize
                                        </p>
                                        <p className="font-display text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                            {formatMoneyCents(contest.prize_cents)}
                                        </p>
                                    </div>
                                </div>
                            </CardHeader>

                            <CardContent className="space-y-5">
                                <div className="prose prose-sm dark:prose-invert max-w-none whitespace-pre-line text-sm leading-relaxed">
                                    {contest.description}
                                </div>

                                {contest.deliverables_summary && (
                                    <div className="bg-muted/40 rounded-lg border p-4">
                                        <p className="mb-1 text-xs font-semibold tracking-wider uppercase">Expected Deliverables</p>
                                        <p className="text-muted-foreground text-sm whitespace-pre-line">{contest.deliverables_summary}</p>
                                    </div>
                                )}

                                {contest.skills.length > 0 && (
                                    <div className="flex flex-wrap gap-2">
                                        {contest.skills.map((skill) => (
                                            <Badge key={skill.id} variant="secondary">
                                                {skill.name}
                                            </Badge>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* Top Bid & Top Application Highlights */}
                        {(topBid || topApplication) && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                {topBid && (
                                    <Card className="border-amber-500/40 bg-amber-500/5">
                                        <CardContent className="space-y-1.5 p-4">
                                            <div className="flex items-center justify-between">
                                                <span className="inline-flex items-center gap-1.5 text-xs font-bold tracking-wider text-amber-700 uppercase dark:text-amber-300">
                                                    <Crown className="size-4" />
                                                    #1 Top Bid
                                                </span>
                                                <Badge className="bg-amber-500 text-white">{topBid.bidcoins_spent} Bidcoins</Badge>
                                            </div>
                                            <p className="font-semibold">{topBid.seller.name}</p>
                                            <p className="text-muted-foreground text-xs">
                                                @{topBid.seller.username} · {topBid.seller.level} · Score {topBid.application_score}/100
                                            </p>
                                        </CardContent>
                                    </Card>
                                )}

                                {topApplication && (
                                    <Card className="border-indigo-500/40 bg-indigo-500/5">
                                        <CardContent className="space-y-1.5 p-4">
                                            <div className="flex items-center justify-between">
                                                <span className="inline-flex items-center gap-1.5 text-xs font-bold tracking-wider text-indigo-700 uppercase dark:text-indigo-300">
                                                    <Award className="size-4" />
                                                    Top Application
                                                </span>
                                                <Badge className="bg-indigo-600 text-white">{topApplication.application_score} / 100</Badge>
                                            </div>
                                            <p className="font-semibold">{topApplication.seller.name}</p>
                                            <p className="text-muted-foreground text-xs">
                                                @{topApplication.seller.username} · {topApplication.bidcoins_spent} Bidcoins ·{' '}
                                                {topApplication.delivery_days}d delivery
                                            </p>
                                        </CardContent>
                                    </Card>
                                )}
                            </div>
                        )}

                        {/* Live Leaderboard */}
                        <Card>
                            <CardHeader className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                <div>
                                    <CardTitle className="text-lg">Live Bidcoin Leaderboard ({leaderboard.length})</CardTitle>
                                    <CardDescription>
                                        Transparent rankings showing Bidcoin stakes, Top Bid leader, and Top Application scores.
                                    </CardDescription>
                                </div>
                                <div className="flex gap-1.5">
                                    {[
                                        ['top_bid', 'Top Bid'],
                                        ['top_application', 'Top Application'],
                                        ['fastest', 'Fastest'],
                                    ].map(([key, label]) => (
                                        <Button
                                            key={key}
                                            type="button"
                                            size="sm"
                                            variant={sort === key ? 'default' : 'outline'}
                                            onClick={() => changeSort(key)}
                                        >
                                            {label}
                                        </Button>
                                    ))}
                                </div>
                            </CardHeader>

                            <CardContent className="space-y-3">
                                {leaderboard.length > 0 ? (
                                    leaderboard.map((bid) => (
                                        <div
                                            key={bid.id}
                                            className={`rounded-xl border p-4 ${
                                                bid.status === 'winner'
                                                    ? 'border-amber-500/60 bg-amber-500/5'
                                                    : bid.is_top_bid
                                                      ? 'border-amber-500/35'
                                                      : ''
                                            }`}
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-3">
                                                <div className="space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        {bid.bid_rank && (
                                                            <span className="bg-muted rounded px-1.5 py-0.5 text-xs font-bold">
                                                                #{bid.bid_rank}
                                                            </span>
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
                                                        {bid.seller.level} · ★ {bid.seller.rating_avg ?? '5.0'} ({bid.seller.reviews_count}) ·
                                                        Delivery in {bid.delivery_days} days
                                                        {bid.boost_count > 0 && ` · Boosted ×${bid.boost_count}`}
                                                    </p>
                                                </div>

                                                <div className="text-right">
                                                    <p className="font-display inline-flex items-center gap-1 text-lg font-extrabold text-amber-600 dark:text-amber-400">
                                                        <Coins className="size-4" />
                                                        {bid.bidcoins_spent} BC
                                                    </p>
                                                    <p className="text-muted-foreground text-xs">App Score: {bid.application_score}/100</p>
                                                </div>
                                            </div>

                                            <div className="bg-muted mt-2.5 h-1.5 w-full overflow-hidden rounded-full">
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

                                            <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                                                {bid.portfolio_url ? (
                                                    <a
                                                        href={bid.portfolio_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="text-brand-600 inline-flex items-center gap-1 hover:underline"
                                                    >
                                                        Portfolio / Demo
                                                        <ExternalLink className="size-3" />
                                                    </a>
                                                ) : (
                                                    <span />
                                                )}

                                                {bid.buyer_rating && (
                                                    <span className="inline-flex items-center gap-1 font-medium text-amber-600 dark:text-amber-400">
                                                        <Star className="size-3.5 fill-current" />
                                                        Buyer Rated {bid.buyer_rating}/5
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    ))
                                ) : (
                                    <p className="text-muted-foreground py-8 text-center text-sm">
                                        No bids yet — be the first seller to claim #1 Top Bid with {contest.min_bidcoins}+ Bidcoins!
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    {/* Right Column: Seller Bid / Boost Panel & Contest Metrics */}
                    <div className="space-y-5">
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Contest Bidding Pulse</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm">
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Minimum Entry</span>
                                    <span className="font-semibold">{contest.min_bidcoins} Bidcoins</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Current Top Bid</span>
                                    <span className="font-semibold text-amber-600 dark:text-amber-400">
                                        {contest.highest_bidcoins > 0 ? `${contest.highest_bidcoins} Bidcoins` : 'None yet'}
                                    </span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Total Staked</span>
                                    <span className="font-semibold">{contest.total_bidcoins_staked} Bidcoins</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">To Take #1 Top Bid</span>
                                    <span className="font-semibold text-emerald-600 dark:text-emerald-400">
                                        {contest.recommended_top_bid}+ Bidcoins
                                    </span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Deadline</span>
                                    <span className="inline-flex items-center gap-1 font-medium">
                                        <Clock className="size-3.5" />
                                        {new Date(contest.ends_at).toLocaleDateString()}
                                    </span>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Existing Seller Bid -> Boost / Withdraw */}
                        {viewerBid && viewerBid.id && (
                            <Card className="border-brand-500/40">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Flame className="size-4 text-amber-500" />
                                        Your Active Contest Bid
                                    </CardTitle>
                                    <CardDescription>
                                        Staked: <strong>{viewerBid.bidcoins_spent} Bidcoins</strong> · Wallet:{' '}
                                        <strong>{viewerBidcoinBalance} BC</strong>
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="flex flex-wrap gap-2">
                                        <Badge variant="outline" className={bidStatusClass(viewerBid.status ?? 'submitted')}>
                                            {viewerBid.status_label}
                                        </Badge>
                                        {viewerBid.bid_rank && <Badge variant="secondary">Bid Rank #{viewerBid.bid_rank}</Badge>}
                                        {viewerBid.is_top_bid && <Badge className="bg-amber-500 text-white">#1 Top Bid</Badge>}
                                    </div>

                                    {contest.is_accepting_bids && (viewerBid.status === 'submitted' || viewerBid.status === 'shortlisted') && (
                                        <div className="space-y-3 border-t pt-3">
                                            <Label htmlFor="extra_boost">Boost Bid (+Bidcoins to climb rank)</Label>
                                            <div className="flex gap-2">
                                                <Input
                                                    id="extra_boost"
                                                    type="number"
                                                    min={1}
                                                    value={extraBoost}
                                                    onChange={(e) => setExtraBoost(e.target.value)}
                                                />
                                                <Button
                                                    type="button"
                                                    className="bg-amber-500 hover:bg-amber-600 text-white"
                                                    onClick={() => handleBoost(viewerBid.id!)}
                                                >
                                                    <Zap className="size-4" />
                                                    Boost
                                                </Button>
                                            </div>
                                            <div className="flex items-center justify-between pt-2">
                                                <Link href={route('seller.bidcoins.index')} className="text-brand-600 text-xs hover:underline">
                                                    Need more Bidcoins?
                                                </Link>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-rose-600"
                                                    onClick={() => handleWithdraw(viewerBid.id!)}
                                                >
                                                    Withdraw ({refundPercentOnWithdraw}% refund)
                                                </Button>
                                            </div>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        {/* New Bid Form for Eligible Seller */}
                        {contest.can_bid && !viewerBid && (
                            <Card className="border-brand-500/35">
                                <CardHeader>
                                    <CardTitle className="flex items-center justify-between text-base">
                                        <span>Place Your Bid</span>
                                        <Badge variant="outline" className="border-amber-500/40 text-amber-600 dark:text-amber-400">
                                            <Coins className="mr-1 size-3.5" />
                                            {viewerBidcoinBalance} BC
                                        </Badge>
                                    </CardTitle>
                                    <CardDescription>
                                        Bid {contest.recommended_top_bid}+ Bidcoins to claim the #1 Top Bid slot immediately.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form onSubmit={submitBid} className="space-y-4">
                                        <div className="grid grid-cols-2 gap-3">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="bidcoins">Bidcoins to Stake</Label>
                                                <Input
                                                    id="bidcoins"
                                                    type="number"
                                                    min={contest.min_bidcoins}
                                                    value={bidForm.data.bidcoins}
                                                    onChange={(e) => bidForm.setData('bidcoins', e.target.value)}
                                                    required
                                                />
                                                <InputError message={bidForm.errors.bidcoins} />
                                            </div>
                                            <div className="space-y-1.5">
                                                <Label htmlFor="delivery_days">Delivery (Days)</Label>
                                                <Input
                                                    id="delivery_days"
                                                    type="number"
                                                    min={1}
                                                    max={180}
                                                    value={bidForm.data.delivery_days}
                                                    onChange={(e) => bidForm.setData('delivery_days', e.target.value)}
                                                    required
                                                />
                                                <InputError message={bidForm.errors.delivery_days} />
                                            </div>
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="pitch">Proposal / Creative Pitch</Label>
                                            <Textarea
                                                id="pitch"
                                                rows={4}
                                                placeholder="Explain your approach, architecture, and why your entry deserves to win..."
                                                value={bidForm.data.pitch}
                                                onChange={(e) => bidForm.setData('pitch', e.target.value)}
                                                required
                                            />
                                            <InputError message={bidForm.errors.pitch} />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="deliverable_highlights">Key Deliverables (Optional)</Label>
                                            <Input
                                                id="deliverable_highlights"
                                                placeholder="e.g. Figma kit, React code, tests..."
                                                value={bidForm.data.deliverable_highlights}
                                                onChange={(e) => bidForm.setData('deliverable_highlights', e.target.value)}
                                            />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="portfolio_url">Portfolio / Demo Link (Optional)</Label>
                                            <Input
                                                id="portfolio_url"
                                                type="url"
                                                placeholder="https://..."
                                                value={bidForm.data.portfolio_url}
                                                onChange={(e) => bidForm.setData('portfolio_url', e.target.value)}
                                            />
                                            <InputError message={bidForm.errors.portfolio_url} />
                                        </div>

                                        <Button
                                            type="submit"
                                            disabled={bidForm.processing}
                                            className="bg-brand-600 hover:bg-brand-700 w-full text-white"
                                        >
                                            <Coins className="size-4" />
                                            Submit Bid ({bidForm.data.bidcoins || contest.min_bidcoins} Bidcoins)
                                        </Button>

                                        {viewerBidcoinBalance < contest.min_bidcoins && (
                                            <Button asChild variant="outline" className="w-full">
                                                <Link href={route('seller.bidcoins.index')}>Buy Bidcoin Pack</Link>
                                            </Button>
                                        )}
                                    </form>
                                </CardContent>
                            </Card>
                        )}

                        {!auth?.user && contest.is_accepting_bids && (
                            <Card>
                                <CardContent className="space-y-3 p-5 text-center">
                                    <Coins className="mx-auto size-7 text-amber-500" />
                                    <p className="font-semibold">Want to compete for {formatMoneyCents(contest.prize_cents)}?</p>
                                    <p className="text-muted-foreground text-xs">
                                        Sign in as a seller to purchase Bidcoins and place your competitive application.
                                    </p>
                                    <Button asChild className="bg-brand-600 hover:bg-brand-700 w-full text-white">
                                        <Link href={route('login')}>Sign In to Bid</Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
