import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Panel } from '@/types';
import { type ContestBidItem, type ContestCardItem, bidStatusClass, contestStatusClass } from '@/types/contest';
import { formatMoneyCents } from '@/types/job';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Award, Ban, Coins, Crown, Sparkles, Star, Trophy } from 'lucide-react';

interface StaffContestDetail extends ContestCardItem {
    description: string;
    deliverables_summary: string | null;
    buyer_email: string;
    moderation_note: string | null;
}

interface Props {
    panel: Panel;
    canModerate: boolean;
    contest: StaffContestDetail;
    bids: ContestBidItem[];
    topBid: ContestBidItem | null;
    topApplication: ContestBidItem | null;
    sort: string;
}

export default function AdminContestShow({ panel, canModerate, contest, bids, topBid, topApplication, sort }: Props) {
    const listHref = panel === 'support' ? '/support/contests' : '/admin/contests';
    const showRoute = panel === 'support' ? 'support.contests.show' : 'admin.contests.show';

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Contests', href: listHref },
        { title: contest.contest_number, href: `${listHref}/${contest.id}` },
    ];

    const disqualify = (bid: ContestBidItem, refund: boolean) => {
        const reason = window.prompt(`Reason for disqualifying @${bid.seller.username}'s bid?`, 'Policy / spam violation');
        if (!reason || reason.trim().length < 5) {
            return;
        }
        router.post(
            route('admin.contests.bids.disqualify', [contest.id, bid.id]),
            { refund, reason: reason.trim() },
            { preserveScroll: true },
        );
    };

    const moderate = (action: string) => {
        const reason = window.prompt(`Moderation note for "${action}" (optional):`, contest.moderation_note ?? '');
        if (reason === null) {
            return;
        }
        router.post(route('admin.contests.moderate', contest.id), { action, reason }, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel={panel}>
            <Head title={`Inspect Contest · ${contest.contest_number}`} />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 lg:flex-row lg:items-start">
                    <div>
                        <Button asChild variant="ghost" size="sm" className="mb-2 -ml-2">
                            <Link href={listHref}>
                                <ArrowLeft className="size-4" />
                                Back to Contests
                            </Link>
                        </Button>
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline" className={contestStatusClass(contest.status)}>
                                {contest.status_label}
                            </Badge>
                            <Badge variant="secondary">{contest.category.name}</Badge>
                            <span className="text-muted-foreground font-mono text-xs">{contest.contest_number}</span>
                        </div>
                        <h1 className="font-display mt-2 text-2xl font-bold">{contest.title}</h1>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Buyer: <strong>{contest.buyer.name}</strong> ({contest.buyer_email}) · Prize:{' '}
                            <strong className="text-emerald-600 dark:text-emerald-400">{formatMoneyCents(contest.prize_cents)}</strong> · Min Bid:{' '}
                            {contest.min_bidcoins} BC · Closes {new Date(contest.ends_at).toLocaleString()}
                        </p>
                    </div>

                    {canModerate && panel === 'admin' && (
                        <div className="flex flex-wrap gap-2">
                            <Button type="button" size="sm" variant="outline" onClick={() => moderate(contest.is_featured ? 'unfeature' : 'feature')}>
                                {contest.is_featured ? 'Remove Featured' : 'Mark Featured'}
                            </Button>
                            {contest.status !== 'awarded' && contest.status !== 'cancelled' && (
                                <Button type="button" size="sm" variant="destructive" onClick={() => moderate('cancel')}>
                                    Cancel &amp; Refund Bidcoins
                                </Button>
                            )}
                            {(contest.status === 'closed' || contest.status === 'cancelled') && (
                                <Button type="button" size="sm" variant="secondary" onClick={() => moderate('reopen')}>
                                    Reopen Contest
                                </Button>
                            )}
                        </div>
                    )}
                </div>

                {/* Top Bid / Top App Overview */}
                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs uppercase">Total Bidcoins Staked</p>
                            <p className="font-display mt-1 text-2xl font-bold text-amber-600 dark:text-amber-400">
                                {contest.total_bidcoins_staked} BC
                            </p>
                            <p className="text-muted-foreground text-xs">{contest.bids_count} active bids</p>
                        </CardContent>
                    </Card>

                    <Card className="border-amber-500/35">
                        <CardContent className="p-4">
                            <p className="inline-flex items-center gap-1 text-xs font-semibold text-amber-700 uppercase dark:text-amber-300">
                                <Crown className="size-3.5" />
                                #1 Top Bid Leader
                            </p>
                            <p className="mt-1 font-semibold">{topBid ? `${topBid.seller.name} (${topBid.bidcoins_spent} BC)` : 'None yet'}</p>
                            <p className="text-muted-foreground text-xs">{topBid ? `@${topBid.seller.username}` : 'No bids'}</p>
                        </CardContent>
                    </Card>

                    <Card className="border-indigo-500/35">
                        <CardContent className="p-4">
                            <p className="inline-flex items-center gap-1 text-xs font-semibold text-indigo-700 uppercase dark:text-indigo-300">
                                <Award className="size-3.5" />
                                Top Application Leader
                            </p>
                            <p className="mt-1 font-semibold">
                                {topApplication ? `${topApplication.seller.name} (${topApplication.application_score}/100)` : 'None yet'}
                            </p>
                            <p className="text-muted-foreground text-xs">{topApplication ? `@${topApplication.seller.username}` : 'No bids'}</p>
                        </CardContent>
                    </Card>
                </div>

                {/* Brief */}
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-base">Contest Brief &amp; Deliverables</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        <p className="whitespace-pre-line">{contest.description}</p>
                        {contest.deliverables_summary && (
                            <p className="text-muted-foreground text-xs">
                                <strong className="text-foreground">Deliverables:</strong> {contest.deliverables_summary}
                            </p>
                        )}
                        {contest.moderation_note && (
                            <p className="rounded-md border border-amber-500/30 bg-amber-500/10 p-2.5 text-xs">
                                <strong>Moderation Note:</strong> {contest.moderation_note}
                            </p>
                        )}
                    </CardContent>
                </Card>

                {/* Full Audit List of All Bids */}
                <Card>
                    <CardHeader className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div>
                            <CardTitle className="text-lg">All Contest Bids ({bids.length})</CardTitle>
                            <CardDescription>Complete bid audit including Bidcoins staked, boosts, private buyer ratings, and moderation actions.</CardDescription>
                        </div>
                        <div className="flex gap-1.5">
                            {[
                                ['top_bid', 'Top Bid'],
                                ['top_application', 'Top Application'],
                                ['newest', 'Newest'],
                            ].map(([key, label]) => (
                                <Button
                                    key={key}
                                    type="button"
                                    size="sm"
                                    variant={sort === key ? 'default' : 'outline'}
                                    onClick={() => router.get(route(showRoute, contest.id), { sort: key }, { preserveState: true })}
                                >
                                    {label}
                                </Button>
                            ))}
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {bids.length > 0 ? (
                            bids.map((bid) => (
                                <div key={bid.id} className="rounded-xl border p-4">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                {bid.bid_rank && <Badge variant="secondary">#{bid.bid_rank}</Badge>}
                                                <span className="font-semibold">{bid.seller.name}</span>
                                                <span className="text-muted-foreground text-xs">@{bid.seller.username}</span>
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
                                                {bid.status === 'winner' && (
                                                    <Badge className="bg-emerald-600 text-white">
                                                        <Trophy className="mr-1 size-3" />
                                                        Winner
                                                    </Badge>
                                                )}
                                            </div>
                                            <p className="text-muted-foreground text-xs">
                                                Level: {bid.seller.level} · Delivery: {bid.delivery_days}d · Boosts: {bid.boost_count} · Score:{' '}
                                                <strong>{bid.application_score}/100</strong>
                                                {bid.buyer_rating && (
                                                    <span className="ml-2 inline-flex items-center gap-0.5 text-amber-600 dark:text-amber-400">
                                                        <Star className="size-3 fill-current" />
                                                        Buyer Rated {bid.buyer_rating}/5
                                                    </span>
                                                )}
                                            </p>
                                        </div>

                                        <div className="text-right">
                                            <p className="font-display inline-flex items-center gap-1 text-lg font-extrabold text-amber-600 dark:text-amber-400">
                                                <Coins className="size-4" />
                                                {bid.bidcoins_spent} BC
                                            </p>
                                        </div>
                                    </div>

                                    <p className="mt-2.5 text-sm whitespace-pre-line">{bid.pitch}</p>
                                    {bid.buyer_note && (
                                        <p className="bg-muted/50 mt-2 rounded p-2 text-xs">
                                            <strong>Buyer Private Note:</strong> {bid.buyer_note}
                                        </p>
                                    )}

                                    {canModerate && panel === 'admin' && bid.status !== 'winner' && bid.status !== 'disqualified' && (
                                        <div className="mt-3 flex justify-end gap-2 border-t pt-3">
                                            <Button type="button" size="sm" variant="outline" onClick={() => disqualify(bid, true)}>
                                                <Ban className="size-3.5" />
                                                Disqualify &amp; Refund BC
                                            </Button>
                                            <Button type="button" size="sm" variant="destructive" onClick={() => disqualify(bid, false)}>
                                                <Ban className="size-3.5" />
                                                Disqualify (No Refund)
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            ))
                        ) : (
                            <p className="text-muted-foreground py-8 text-center text-sm">No bids placed on this contest yet.</p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
