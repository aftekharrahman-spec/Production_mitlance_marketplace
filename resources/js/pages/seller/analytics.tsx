import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import {
    Activity,
    Award,
    BarChart3,
    CheckCircle2,
    Eye,
    Heart,
    Lightbulb,
    MousePointerClick,
    Pencil,
    RefreshCw,
    ShoppingBag,
    Sparkles,
    TrendingUp,
} from 'lucide-react';
import { useState } from 'react';

interface PillarMetric {
    score: number;
    max: number;
    normalized: number;
    [key: string]: number | string | boolean;
}

interface RankingBreakdown {
    pillars?: {
        rating: PillarMetric;
        reliability: PillarMetric;
        conversion: PillarMetric;
        authority: PillarMetric;
        quality: PillarMetric;
        freshness: PillarMetric;
    };
    modifiers?: {
        is_featured: boolean;
        featured_boost: number;
        admin_boost_score: number;
    };
    raw_pillar_total?: number;
    final_score?: number;
    tier_label?: string;
    optimization_tips?: string[];
}

interface SellerAnalyticsGig {
    id: number;
    title: string;
    slug: string;
    status: string;
    status_label: string;
    category: string | null;
    subcategory: string | null;
    min_price_cents: number | null;
    impressions_count: number;
    clicks_count: number;
    orders_count: number;
    saves_count: number;
    ctr_percent: number;
    cvr_percent: number;
    ranking_score: number;
    is_featured: boolean;
    admin_boost_score: number;
    ranking_breakdown: RankingBreakdown | null;
    ranked_at: string | null;
}

interface AnalyticsSummary {
    total_gigs: number;
    active_gigs: number;
    featured_gigs: number;
    avg_ranking_score: number;
    total_impressions: number;
    total_clicks: number;
    total_orders: number;
    total_saves: number;
    overall_ctr_percent: number;
    overall_cvr_percent: number;
    seller_level: string;
    completion_rate: number;
    on_time_rate: number;
    rating_avg: number | null;
    reviews_count: number;
    is_pro_verified: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Seller Studio', href: '/seller/gigs' },
    { title: 'Ranking & Analytics', href: '/seller/analytics' },
];

const pillarLabels: Record<string, { title: string; subtitle: string }> = {
    rating: {
        title: 'Bayesian Rating & Reviews',
        subtitle: 'Confidence-weighted review average + review volume',
    },
    reliability: {
        title: 'Order Fulfillment Reliability',
        subtitle: 'Completion rate, on-time delivery & 90d cancellation health',
    },
    conversion: {
        title: 'Funnel Conversion (CTR & CVR)',
        subtitle: 'Click-through rate, order conversion & buyer saves',
    },
    authority: {
        title: 'Seller Tier & Pro Authority',
        subtitle: 'Earned seller level & Pro verification status',
    },
    quality: {
        title: 'Listing Completeness',
        subtitle: '3-tier packages, gallery media, FAQs, tags & rich copy',
    },
    freshness: {
        title: 'Momentum & Queue Balance',
        subtitle: 'New-gig honeymoon boost, 30d sales velocity & queue load',
    },
};

export default function SellerAnalyticsPage({ summary, gigs }: { summary: AnalyticsSummary; gigs: SellerAnalyticsGig[] }) {
    const [refreshing, setRefreshing] = useState(false);

    const refreshScores = () => {
        setRefreshing(true);
        router.post(
            route('seller.analytics.refresh'),
            {},
            {
                preserveScroll: true,
                onFinish: () => setRefreshing(false),
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Gig Ranking & Funnel Analytics" />

            <div className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Gig Ranking &amp; Funnel Analytics</h1>
                            <Badge variant="secondary" className="gap-1">
                                <Award className="size-3.5" /> {summary.seller_level}
                            </Badge>
                            {summary.is_pro_verified && <Badge className="bg-brand-600 text-white">Pro Verified</Badge>}
                        </div>
                        <p className="text-muted-foreground text-sm">
                            Track your Fiverr-style 6-pillar search ranking score, buyer conversion funnel, and actionable optimization tips.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button variant="outline" size="sm" onClick={refreshScores} disabled={refreshing}>
                            <RefreshCw className={cn('size-4', refreshing && 'animate-spin')} />
                            Refresh My Ranking Scores
                        </Button>
                        <Button size="sm" className="bg-brand-600 hover:bg-brand-700 text-white" asChild>
                            <Link href={route('seller.gigs.index')}>Manage Gigs</Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium uppercase">Avg Ranking Score</p>
                                <p className="font-display mt-1 text-2xl font-bold">{summary.avg_ranking_score.toFixed(1)} / 100</p>
                                <p className="text-muted-foreground mt-0.5 text-xs">
                                    {summary.active_gigs} active · {summary.featured_gigs} Mitlance&apos;s Choice
                                </p>
                            </div>
                            <div className="bg-brand-500/10 text-brand-600 dark:text-brand-400 flex size-11 items-center justify-center rounded-xl">
                                <TrendingUp className="size-5" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium uppercase">Impressions &amp; Clicks</p>
                                <p className="font-display mt-1 text-2xl font-bold">
                                    {summary.total_impressions.toLocaleString()}{' '}
                                    <span className="text-muted-foreground text-sm font-normal">/ {summary.total_clicks.toLocaleString()}</span>
                                </p>
                                <p className="text-muted-foreground mt-0.5 text-xs">
                                    Click-Through Rate (CTR): <span className="text-foreground font-semibold">{summary.overall_ctr_percent}%</span>
                                </p>
                            </div>
                            <div className="flex size-11 items-center justify-center rounded-xl bg-cyan-500/10 text-cyan-600 dark:text-cyan-400">
                                <MousePointerClick className="size-5" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium uppercase">Orders &amp; Conversion</p>
                                <p className="font-display mt-1 text-2xl font-bold">{summary.total_orders.toLocaleString()}</p>
                                <p className="text-muted-foreground mt-0.5 text-xs">
                                    Order CVR: <span className="text-foreground font-semibold">{summary.overall_cvr_percent}%</span> ·{' '}
                                    {summary.total_saves} saves
                                </p>
                            </div>
                            <div className="flex size-11 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                                <ShoppingBag className="size-5" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-muted-foreground text-xs font-medium uppercase">Reliability &amp; Rating</p>
                                <p className="font-display mt-1 text-2xl font-bold">
                                    {summary.completion_rate.toFixed(0)}%{' '}
                                    <span className="text-muted-foreground text-sm font-normal">completion</span>
                                </p>
                                <p className="text-muted-foreground mt-0.5 text-xs">
                                    {summary.on_time_rate.toFixed(0)}% on-time ·{' '}
                                    {summary.rating_avg ? `${summary.rating_avg.toFixed(2)}★ (${summary.reviews_count})` : 'No reviews yet'}
                                </p>
                            </div>
                            <div className="flex size-11 items-center justify-center rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-400">
                                <Activity className="size-5" />
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {gigs.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center justify-center py-14 text-center">
                            <BarChart3 className="text-muted-foreground/50 mb-3 size-10" />
                            <h2 className="font-display text-lg font-semibold">No gigs to analyze yet</h2>
                            <p className="text-muted-foreground mt-1 max-w-md text-sm">
                                Create and publish your first gig to unlock real-time search ranking diagnostics and conversion funnel insights.
                            </p>
                            <Button className="bg-brand-600 hover:bg-brand-700 mt-4 text-white" asChild>
                                <Link href={route('seller.gigs.create')}>Create Your First Gig</Link>
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-4">
                        {gigs.map((gig) => {
                            const pillars = gig.ranking_breakdown?.pillars;
                            const tips = gig.ranking_breakdown?.optimization_tips ?? [];

                            return (
                                <Card key={gig.id} className="overflow-hidden">
                                    <CardHeader className="bg-muted/30 border-b pb-4">
                                        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                            <div className="space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <CardTitle className="text-base">{gig.title}</CardTitle>
                                                    <Badge variant="outline" className="text-[11px]">
                                                        {gig.status_label}
                                                    </Badge>
                                                    {gig.is_featured && (
                                                        <Badge className="from-brand-600 bg-gradient-to-r to-cyan-500 text-[10px] text-white">
                                                            <Sparkles className="mr-1 size-3" /> Mitlance&apos;s Choice
                                                        </Badge>
                                                    )}
                                                    {gig.ranking_breakdown?.tier_label && (
                                                        <Badge variant="secondary" className="text-[11px]">
                                                            {gig.ranking_breakdown.tier_label}
                                                        </Badge>
                                                    )}
                                                </div>
                                                <CardDescription className="flex flex-wrap items-center gap-3 text-xs">
                                                    {gig.category && <span>{gig.category}</span>}
                                                    <span className="inline-flex items-center gap-1">
                                                        <Eye className="size-3.5" /> {gig.impressions_count} impressions
                                                    </span>
                                                    <span className="inline-flex items-center gap-1">
                                                        <MousePointerClick className="size-3.5" /> {gig.clicks_count} clicks ({gig.ctr_percent}% CTR)
                                                    </span>
                                                    <span className="inline-flex items-center gap-1">
                                                        <ShoppingBag className="size-3.5" /> {gig.orders_count} orders ({gig.cvr_percent}% CVR)
                                                    </span>
                                                    <span className="inline-flex items-center gap-1">
                                                        <Heart className="size-3.5" /> {gig.saves_count} saves
                                                    </span>
                                                </CardDescription>
                                            </div>

                                            <div className="flex items-center gap-3">
                                                <div className="text-right">
                                                    <span className="text-muted-foreground block text-[10px] font-semibold uppercase">
                                                        Ranking Score
                                                    </span>
                                                    <span className="font-display text-brand-600 dark:text-brand-400 text-2xl font-bold">
                                                        {gig.ranking_score.toFixed(1)}
                                                        <span className="text-muted-foreground text-xs font-normal"> / 100</span>
                                                    </span>
                                                </div>
                                                <Button size="sm" variant="outline" asChild>
                                                    <Link href={route('seller.gigs.edit', { gig: gig.id })}>
                                                        <Pencil className="size-3.5" /> Optimize
                                                    </Link>
                                                </Button>
                                            </div>
                                        </div>
                                    </CardHeader>

                                    <CardContent className="space-y-4 p-4 sm:p-6">
                                        {pillars && (
                                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                                {Object.entries(pillars).map(([key, pillar]) => {
                                                    const meta = pillarLabels[key] ?? { title: key, subtitle: '' };
                                                    const pct = Math.min(100, Math.round((pillar.normalized ?? 0) * 100));

                                                    return (
                                                        <div key={key} className="rounded-xl border p-3">
                                                            <div className="flex items-center justify-between text-xs font-semibold">
                                                                <span>{meta.title}</span>
                                                                <span className="font-mono">
                                                                    {pillar.score} / {pillar.max} pts
                                                                </span>
                                                            </div>
                                                            <p className="text-muted-foreground mt-0.5 text-[11px]">{meta.subtitle}</p>
                                                            <div className="bg-muted mt-2 h-2 overflow-hidden rounded-full">
                                                                <div
                                                                    className={cn(
                                                                        'h-full rounded-full transition-all',
                                                                        pct >= 75 ? 'bg-emerald-500' : pct >= 50 ? 'bg-brand-600' : 'bg-amber-500',
                                                                    )}
                                                                    style={{ width: `${pct}%` }}
                                                                />
                                                            </div>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        )}

                                        {tips.length > 0 && (
                                            <div className="bg-brand-500/[0.04] border-brand-500/20 rounded-xl border p-3.5">
                                                <div className="mb-2 flex items-center gap-1.5 text-xs font-semibold">
                                                    <Lightbulb className="text-brand-600 dark:text-brand-400 size-4" />
                                                    Actionable Ranking Optimization Recommendations
                                                </div>
                                                <ul className="space-y-1.5 text-xs">
                                                    {tips.map((tip, idx) => (
                                                        <li key={idx} className="text-muted-foreground flex items-start gap-2">
                                                            <CheckCircle2 className="text-brand-600 mt-0.5 size-3.5 shrink-0" />
                                                            <span>{tip}</span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
