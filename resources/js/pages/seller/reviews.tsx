import { PaginationBar } from '@/components/jobs/job-badges';
import { ReviewCard, type ReviewItem } from '@/components/reviews/review-components';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type PaginationMeta } from '@/types/job';
import { Head } from '@inertiajs/react';
import { Award, CheckCircle2, Star, TrendingUp } from 'lucide-react';

interface LevelProgress {
    current_level: string;
    current_label: string;
    next_level: string | null;
    next_label: string | null;
    metrics: {
        completed_orders_count: number;
        completion_rate: number;
        on_time_rate: number;
        rating_avg: number | null;
        reviews_count: number;
        lifetime_net_cents: number;
    };
    next_requirements: {
        min_orders: number;
        min_earnings_cents: number;
        min_rating: number;
        min_reviews: number;
        min_completion_rate: number;
        min_on_time_rate: number;
    } | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Reviews & Seller Level', href: '/seller/reviews' }];

export default function SellerReviews({
    levelProgress,
    reviews,
    pagination,
}: {
    levelProgress: LevelProgress;
    reviews: ReviewItem[];
    pagination: PaginationMeta;
}) {
    const { formatUsd } = useCurrency();
    const m = levelProgress.metrics;
    const req = levelProgress.next_requirements;

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Reviews & Seller Level Progression" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex items-center gap-2.5">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Reputation &amp; Reviews</h1>
                            <Badge className="bg-brand-600 text-white">{levelProgress.current_label}</Badge>
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Seller tier metrics evaluate nightly from completed orders, on-time deliveries, earnings, and verified buyer reviews.
                        </p>
                    </div>
                </div>

                {/* Metrics Strip */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">Average Rating</p>
                            <p className="font-display mt-1.5 flex items-center gap-1.5 text-2xl font-extrabold text-amber-500">
                                <Star className="size-5 fill-amber-400 text-amber-400" />
                                {m.rating_avg !== null ? m.rating_avg.toFixed(2) : '—'}
                            </p>
                            <p className="text-muted-foreground text-xs">{m.reviews_count} public review(s)</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">Completed Engagements</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold">{m.completed_orders_count}</p>
                            <p className="text-muted-foreground text-xs">Orders + finished contracts</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">Completion &amp; On-Time</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                {m.completion_rate.toFixed(0)}% / {m.on_time_rate.toFixed(0)}%
                            </p>
                            <p className="text-muted-foreground text-xs">Completion · Delivery SLA</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">Lifetime Net Earnings</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold">{formatUsd(m.lifetime_net_cents)}</p>
                            <p className="text-muted-foreground text-xs">Escrow released to date</p>
                        </CardContent>
                    </Card>
                </div>

                {/* Next Level Progress */}
                <Card className="border-brand-500/25 bg-brand-500/5">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-lg">
                            <Award className="text-brand-500 size-5" />
                            {levelProgress.next_label ? `Path to ${levelProgress.next_label}` : 'Highest Seller Tier Achieved'}
                        </CardTitle>
                        <CardDescription>
                            {levelProgress.next_label
                                ? 'Meet every target below to automatically unlock your next badge and higher gig slots.'
                                : 'Top Rated status grants the maximum 30 active gig slots and priority marketplace trust.'}
                        </CardDescription>
                    </CardHeader>
                    {req && (
                        <CardContent className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                            {[
                                {
                                    label: 'Completed Orders/Contracts',
                                    current: String(m.completed_orders_count),
                                    target: String(req.min_orders),
                                    met: m.completed_orders_count >= req.min_orders,
                                },
                                {
                                    label: 'Lifetime Net Earnings',
                                    current: formatUsd(m.lifetime_net_cents),
                                    target: formatUsd(req.min_earnings_cents),
                                    met: m.lifetime_net_cents >= req.min_earnings_cents,
                                },
                                {
                                    label: 'Rating & Reviews',
                                    current: `${m.rating_avg ? m.rating_avg.toFixed(1) : '0.0'} (${m.reviews_count})`,
                                    target: `${req.min_rating}+ (${req.min_reviews}+)`,
                                    met: (m.rating_avg ?? 0) >= req.min_rating && m.reviews_count >= req.min_reviews,
                                },
                                {
                                    label: 'On-Time & Completion',
                                    current: `${m.on_time_rate.toFixed(0)}% / ${m.completion_rate.toFixed(0)}%`,
                                    target: `${req.min_on_time_rate}% / ${req.min_completion_rate}%`,
                                    met: m.on_time_rate >= req.min_on_time_rate && m.completion_rate >= req.min_completion_rate,
                                },
                            ].map((item) => (
                                <div key={item.label} className="bg-background rounded-xl border p-3.5">
                                    <div className="flex items-center justify-between text-xs font-medium">
                                        <span className="text-muted-foreground">{item.label}</span>
                                        {item.met ? (
                                            <CheckCircle2 className="size-4 text-emerald-500" />
                                        ) : (
                                            <TrendingUp className="text-brand-500 size-4" />
                                        )}
                                    </div>
                                    <p className="font-display mt-1 font-bold">{item.current}</p>
                                    <p className="text-muted-foreground text-[11px]">Target: {item.target}</p>
                                </div>
                            ))}
                        </CardContent>
                    )}
                </Card>

                {/* Reviews List */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">Verified Client Reviews</CardTitle>
                        <CardDescription>Respond publicly once per review to build buyer confidence.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {reviews.length > 0 ? (
                            <div className="space-y-3">
                                {reviews.map((review) => (
                                    <ReviewCard key={review.id} review={review} />
                                ))}
                            </div>
                        ) : (
                            <p className="text-muted-foreground py-8 text-center text-sm">
                                No buyer reviews published yet. Complete an order or contract to receive feedback.
                            </p>
                        )}
                        <PaginationBar pagination={pagination} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
