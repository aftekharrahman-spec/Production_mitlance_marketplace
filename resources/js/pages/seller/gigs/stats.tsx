import { DeltaBadge, GigPerformanceChart, type TimeSeriesPayload } from '@/components/gigs/gig-performance-chart';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Award,
    CheckCircle2,
    DollarSign,
    Edit3,
    Eye,
    Filter,
    Heart,
    Layers,
    Lightbulb,
    MousePointerClick,
    Package,
    Pause,
    Play,
    ShoppingBag,
    Sparkles,
    Star,
    TrendingUp,
} from 'lucide-react';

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
    tier_label?: string;
    optimization_tips?: string[];
}

interface GigStatsDetail {
    id: number;
    title: string;
    slug: string;
    status: string;
    status_label: string;
    rejection_reason: string | null;
    has_three_packages: boolean;
    min_price_cents: number | null;
    cover_url: string | null;
    category: { id: number; name: string; slug: string } | null;
    subcategory: { id: number; name: string; slug: string } | null;
    service_type: { id: number; name: string; slug: string } | null;
    description_text: string | null;
    tags: string[];
    faqs: { id: number; question: string; answer: string }[];
    extras: { id: number; title: string; price_cents: number; extra_days: number }[];
    requirements_count: number;
    media_count: number;
    ranking_score: number;
    is_featured: boolean;
    admin_boost_score: number;
    ranking_breakdown: RankingBreakdown | null;
    published_at: string | null;
    ranked_at: string | null;
}

interface GigPerformanceMetrics {
    impressions_count: number;
    clicks_count: number;
    ctr_percent: number;
    orders_count: number;
    cvr_percent: number;
    saves_count: number;
    active_queue_count: number;
    completed_orders_count: number;
    cancelled_orders_count: number;
    cancellation_rate: number;
    revenue_cents: number;
    avg_order_value_cents: number;
    reviews_count: number;
    rating_avg: number | null;
}

interface PackageBreakdownItem {
    tier: string;
    label: string;
    name: string;
    price_cents: number;
    delivery_days: number;
    orders_count: number;
    revenue_cents: number;
    share_percent: number;
}

interface CategoryBenchmarks {
    category_name: string;
    peer_gigs_count: number;
    gig_ctr_percent: number;
    category_ctr_percent: number;
    gig_cvr_percent: number;
    category_cvr_percent: number;
    gig_ranking_score: number;
    category_ranking_score: number;
    gig_min_price_cents: number;
    category_min_price_cents: number;
    percentile_rank: number;
}

interface RecentOrderItem {
    id: number;
    order_number: string;
    package_tier: string;
    package_name: string;
    status: string;
    status_label: string;
    seller_net_cents: number;
    total_cents: number;
    buyer: { name: string; username: string | null; country_code: string | null };
    created_at: string | null;
    due_at: string | null;
}

interface RecentReviewItem {
    id: number;
    overall_rating: number;
    rating_communication: number;
    rating_quality: number;
    rating_value: number;
    comment: string;
    reviewer_name: string;
    reviewer_country: string | null;
    created_at: string | null;
}

const pillarTitles: Record<string, string> = {
    rating: 'Bayesian Rating & Reviews',
    reliability: 'Order Fulfillment Reliability',
    conversion: 'Funnel Conversion (CTR & CVR)',
    authority: 'Seller Tier & Pro Authority',
    quality: 'Listing Completeness Quality',
    freshness: 'Momentum & Queue Balance',
};

export default function SellerGigStatsPage({
    activeRange = 30,
    gig,
    performance,
    timeSeries,
    packageBreakdown,
    categoryBenchmarks,
    recentOrders,
    recentReviews,
}: {
    activeRange: number;
    gig: GigStatsDetail;
    performance: GigPerformanceMetrics;
    timeSeries: TimeSeriesPayload;
    packageBreakdown: PackageBreakdownItem[];
    categoryBenchmarks: CategoryBenchmarks;
    recentOrders: RecentOrderItem[];
    recentReviews: RecentReviewItem[];
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Seller Studio', href: '/dashboard' },
        { title: 'My Gigs', href: '/seller/gigs' },
        { title: 'Gig Performance & Details', href: `/seller/gigs/${gig.id}/stats` },
    ];

    const handleRangeChange = (nextRange: number) => {
        router.get(route('seller.gigs.stats', gig.id), { range: nextRange }, { preserveScroll: true, preserveState: true });
    };

    const pillars = gig.ranking_breakdown?.pillars;
    const tips = gig.ranking_breakdown?.optimization_tips ?? [];

    const funnelStages = [
        {
            stage: '1. Marketplace Impressions',
            count: performance.impressions_count,
            rateLabel: '100% Top of Funnel',
            pct: 100,
            color: 'bg-indigo-500',
        },
        {
            stage: '2. Gig Page Clicks',
            count: performance.clicks_count,
            rateLabel: `${performance.ctr_percent}% Click-Through Rate`,
            pct: Math.max(8, Math.min(100, performance.ctr_percent * 5)),
            color: 'bg-sky-500',
        },
        {
            stage: '3. Orders Placed',
            count: performance.orders_count,
            rateLabel: `${performance.cvr_percent}% Conversion from Clicks`,
            pct: Math.max(6, Math.min(100, performance.cvr_percent * 3.5)),
            color: 'bg-emerald-500',
        },
        {
            stage: '4. Completed Orders',
            count: performance.completed_orders_count,
            rateLabel: `${(100 - performance.cancellation_rate).toFixed(1)}% Fulfillment Success`,
            pct: Math.max(6, Math.min(100, 100 - performance.cancellation_rate)),
            color: 'bg-brand-600',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title={`${gig.title} · Performance & Marketplace Insights`} />

            <div className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 sm:p-6">
                {/* Top Header */}
                <div className="flex flex-col justify-between gap-4 lg:flex-row lg:items-start">
                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <Button variant="ghost" size="sm" className="-ms-2 h-7 px-2 text-xs" asChild>
                                <Link href={route('seller.gigs.index')}>
                                    <ArrowLeft className="size-3.5" /> Back to My Gigs
                                </Link>
                            </Button>
                            <Badge variant="secondary">{gig.status_label}</Badge>
                            {gig.is_featured && (
                                <Badge className="from-brand-600 bg-gradient-to-r to-cyan-500 text-white">
                                    <Sparkles className="mr-1 size-3" /> Mitlance&apos;s Choice
                                </Badge>
                            )}
                            <Badge variant="outline" className="font-mono">
                                Rank Score: {gig.ranking_score.toFixed(1)} / 100 ({gig.ranking_breakdown?.tier_label ?? 'Standard'})
                            </Badge>
                            <Badge variant="outline" className="text-emerald-600 dark:text-emerald-400">
                                Top {100 - categoryBenchmarks.percentile_rank + 1}% in {categoryBenchmarks.category_name}
                            </Badge>
                        </div>

                        <h1 className="font-display text-xl font-bold tracking-tight sm:text-2xl">{gig.title}</h1>

                        <p className="text-muted-foreground text-xs sm:text-sm">
                            {gig.category?.name ?? 'Uncategorized'}
                            {gig.subcategory ? ` · ${gig.subcategory.name}` : ''}
                            {gig.service_type ? ` · ${gig.service_type.name}` : ''}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {(gig.status === 'active' || gig.status === 'paused') && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => router.patch(route('seller.gigs.toggle-pause', gig.id), {}, { preserveScroll: true })}
                            >
                                {gig.status === 'active' ? (
                                    <>
                                        <Pause className="size-3.5" /> Pause Gig
                                    </>
                                ) : (
                                    <>
                                        <Play className="size-3.5" /> Activate Gig
                                    </>
                                )}
                            </Button>
                        )}
                        <Button size="sm" variant="outline" asChild>
                            <Link href={route('seller.gigs.preview', gig.id)}>
                                <Eye className="size-3.5" /> Buyer Preview
                            </Link>
                        </Button>
                        <Button size="sm" className="bg-brand-600 hover:bg-brand-700 text-white" asChild>
                            <Link href={route('seller.gigs.edit', gig.id)}>
                                <Edit3 className="size-3.5" /> Edit Gig
                            </Link>
                        </Button>
                    </div>
                </div>

                {/* 6 KPI Cards */}
                <div className="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    <Card>
                        <CardContent className="p-4">
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground text-[11px] font-semibold uppercase">Impressions</span>
                                <Eye className="text-brand-500 size-4" />
                            </div>
                            <p className="font-display mt-1.5 text-2xl font-bold">{performance.impressions_count.toLocaleString()}</p>
                            <div className="mt-1 flex items-center justify-between text-[11px]">
                                <span className="text-muted-foreground">
                                    {activeRange}d: {timeSeries.totals.impressions.toLocaleString()}
                                </span>
                                <DeltaBadge value={timeSeries.deltas.impressions_pct} />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-4">
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground text-[11px] font-semibold uppercase">Clicks</span>
                                <MousePointerClick className="size-4 text-sky-500" />
                            </div>
                            <p className="font-display mt-1.5 text-2xl font-bold">{performance.clicks_count.toLocaleString()}</p>
                            <div className="mt-1 flex items-center justify-between text-[11px]">
                                <span className="text-muted-foreground">
                                    {activeRange}d: {timeSeries.totals.clicks.toLocaleString()}
                                </span>
                                <DeltaBadge value={timeSeries.deltas.clicks_pct} />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-4">
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground text-[11px] font-semibold uppercase">CTR %</span>
                                <TrendingUp className="size-4 text-amber-500" />
                            </div>
                            <p className="font-display mt-1.5 text-2xl font-bold">{performance.ctr_percent}%</p>
                            <p className="text-muted-foreground mt-1 text-[11px]">
                                Category Avg: <strong className="text-foreground">{categoryBenchmarks.category_ctr_percent}%</strong>
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-4">
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground text-[11px] font-semibold uppercase">Orders</span>
                                <ShoppingBag className="size-4 text-emerald-500" />
                            </div>
                            <p className="font-display mt-1.5 text-2xl font-bold">{performance.orders_count.toLocaleString()}</p>
                            <div className="mt-1 flex items-center justify-between text-[11px]">
                                <span className="text-muted-foreground">Queue: {performance.active_queue_count}</span>
                                <DeltaBadge value={timeSeries.deltas.orders_pct} />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-4">
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground text-[11px] font-semibold uppercase">Conversion (CVR)</span>
                                <Filter className="size-4 text-violet-500" />
                            </div>
                            <p className="font-display mt-1.5 text-2xl font-bold">{performance.cvr_percent}%</p>
                            <p className="text-muted-foreground mt-1 text-[11px]">
                                Category Avg: <strong className="text-foreground">{categoryBenchmarks.category_cvr_percent}%</strong>
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-4">
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground text-[11px] font-semibold uppercase">Net Revenue</span>
                                <DollarSign className="size-4 text-pink-500" />
                            </div>
                            <p className="font-display mt-1.5 text-2xl font-bold">${Math.round(performance.revenue_cents / 100).toLocaleString()}</p>
                            <p className="text-muted-foreground mt-1 text-[11px]">
                                Avg Order: <strong className="text-foreground">${Math.round(performance.avg_order_value_cents / 100)}</strong>
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Interactive Graphical Time-Series Chart */}
                <GigPerformanceChart
                    title="Gig Daily Performance Graph"
                    description="Track how this gig performs day by day across search impressions, clicks, CTR %, orders, and net revenue."
                    series={timeSeries}
                    activeRange={activeRange}
                    onRangeChange={handleRangeChange}
                />

                {/* Conversion Funnel + Category Benchmarks */}
                <div className="grid gap-6 lg:grid-cols-12">
                    <Card className="lg:col-span-6">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">Buyer Conversion Funnel</CardTitle>
                            <CardDescription className="text-xs">
                                How marketplace browsers progress from search impressions to completed orders on this gig.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {funnelStages.map((s) => (
                                <div key={s.stage} className="space-y-1.5">
                                    <div className="flex items-center justify-between text-xs">
                                        <span className="font-semibold">{s.stage}</span>
                                        <div className="flex items-center gap-2">
                                            <span className="text-muted-foreground text-[11px]">{s.rateLabel}</span>
                                            <span className="font-mono font-bold">{s.count.toLocaleString()}</span>
                                        </div>
                                    </div>
                                    <div className="bg-muted h-2.5 overflow-hidden rounded-full">
                                        <div className={cn('h-full rounded-full transition-all', s.color)} style={{ width: `${s.pct}%` }} />
                                    </div>
                                </div>
                            ))}

                            <div className="bg-muted/40 flex flex-wrap items-center justify-between gap-2 rounded-xl border p-3 text-xs">
                                <span className="inline-flex items-center gap-1.5">
                                    <Heart className="size-3.5 text-rose-500" /> Bookmarked by <strong>{performance.saves_count}</strong> buyers
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <Star className="size-3.5 fill-amber-500 text-amber-500" />
                                    {performance.rating_avg
                                        ? `${performance.rating_avg.toFixed(2)}★ (${performance.reviews_count} reviews)`
                                        : 'No reviews yet'}
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-6">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center justify-between text-base">
                                <span>Category Benchmark Comparison</span>
                                <Badge variant="secondary" className="text-[11px]">
                                    {categoryBenchmarks.category_name} ({categoryBenchmarks.peer_gigs_count} peer gigs)
                                </Badge>
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Side-by-side comparison of your gig against the live {categoryBenchmarks.category_name} category average.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {[
                                {
                                    metric: 'Click-Through Rate (CTR)',
                                    yours: `${categoryBenchmarks.gig_ctr_percent}%`,
                                    benchmark: `${categoryBenchmarks.category_ctr_percent}%`,
                                    winning: categoryBenchmarks.gig_ctr_percent >= categoryBenchmarks.category_ctr_percent,
                                },
                                {
                                    metric: 'Order Conversion Rate (CVR)',
                                    yours: `${categoryBenchmarks.gig_cvr_percent}%`,
                                    benchmark: `${categoryBenchmarks.category_cvr_percent}%`,
                                    winning: categoryBenchmarks.gig_cvr_percent >= categoryBenchmarks.category_cvr_percent,
                                },
                                {
                                    metric: 'Search Ranking Score',
                                    yours: `${categoryBenchmarks.gig_ranking_score.toFixed(1)} / 100`,
                                    benchmark: `${categoryBenchmarks.category_ranking_score.toFixed(1)} / 100`,
                                    winning: categoryBenchmarks.gig_ranking_score >= categoryBenchmarks.category_ranking_score,
                                },
                                {
                                    metric: 'Starting Package Price',
                                    yours: `$${Math.round(categoryBenchmarks.gig_min_price_cents / 100)}`,
                                    benchmark: `$${Math.round(categoryBenchmarks.category_min_price_cents / 100)}`,
                                    winning: true,
                                },
                            ].map((row) => (
                                <div key={row.metric} className="flex items-center justify-between rounded-xl border p-3 text-xs">
                                    <span className="font-medium">{row.metric}</span>
                                    <div className="flex items-center gap-3">
                                        <span className="text-muted-foreground">Cat Avg: {row.benchmark}</span>
                                        <Badge
                                            variant={row.winning ? 'default' : 'secondary'}
                                            className={cn('font-mono', row.winning && 'bg-emerald-600 text-white')}
                                        >
                                            You: {row.yours}
                                        </Badge>
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>

                {/* Package Tier Breakdown + 6-Pillar Ranking Diagnostics */}
                <div className="grid gap-6 lg:grid-cols-12">
                    <Card className="lg:col-span-5">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Layers className="text-brand-600 size-4" />
                                Package Tier Sales Mix
                            </CardTitle>
                            <CardDescription className="text-xs">Orders and net revenue generated by each active pricing package.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {packageBreakdown.map((pkg) => (
                                <div key={pkg.tier} className="space-y-2 rounded-xl border p-3.5 text-xs">
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <Badge variant="outline" className="mr-2 uppercase">
                                                {pkg.label}
                                            </Badge>
                                            <span className="font-semibold">{pkg.name}</span>
                                        </div>
                                        <span className="font-display text-sm font-bold">${Math.round(pkg.price_cents / 100)}</span>
                                    </div>
                                    <div className="text-muted-foreground flex items-center justify-between text-[11px]">
                                        <span>
                                            {pkg.orders_count} orders ({pkg.share_percent}% share) · {pkg.delivery_days}d delivery
                                        </span>
                                        <span className="font-mono font-semibold text-emerald-600 dark:text-emerald-400">
                                            ${Math.round(pkg.revenue_cents / 100).toLocaleString()} net
                                        </span>
                                    </div>
                                    <div className="bg-muted h-1.5 overflow-hidden rounded-full">
                                        <div className="bg-brand-600 h-full rounded-full" style={{ width: `${Math.max(4, pkg.share_percent)}%` }} />
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-7">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Award className="text-brand-600 size-4" />
                                6-Pillar Search Ranking Breakdown &amp; Optimization
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Exact algorithmic weights determining where this gig ranks in buyer search results.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {pillars && (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {Object.entries(pillars).map(([key, pillar]) => {
                                        const pct = Math.min(100, Math.round((pillar.normalized ?? 0) * 100));
                                        return (
                                            <div key={key} className="rounded-xl border p-3 text-xs">
                                                <div className="flex items-center justify-between font-semibold">
                                                    <span>{pillarTitles[key] ?? key}</span>
                                                    <span className="font-mono">
                                                        {pillar.score} / {pillar.max} pts
                                                    </span>
                                                </div>
                                                <div className="bg-muted mt-2 h-2 overflow-hidden rounded-full">
                                                    <div
                                                        className={cn(
                                                            'h-full rounded-full',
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
                                <div className="bg-brand-500/[0.04] border-brand-500/20 rounded-xl border p-3.5 text-xs">
                                    <div className="mb-2 flex items-center gap-1.5 font-semibold">
                                        <Lightbulb className="text-brand-600 size-4" />
                                        Actionable Optimization Checklist
                                    </div>
                                    <ul className="space-y-1.5">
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
                </div>

                {/* Gig Details Snapshot & Recent Orders / Reviews */}
                <div className="grid gap-6 lg:grid-cols-12">
                    <Card className="lg:col-span-6">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Package className="text-brand-600 size-4" />
                                Gig Specification &amp; Details
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Summary of your gig&apos;s scope, tags, FAQs, extras, and buyer requirements.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 text-xs">
                            <div className="grid grid-cols-3 gap-2 rounded-xl border p-3 text-center">
                                <div>
                                    <span className="text-muted-foreground block text-[10px] uppercase">Gallery Media</span>
                                    <span className="font-display text-base font-bold">{gig.media_count} files</span>
                                </div>
                                <div>
                                    <span className="text-muted-foreground block text-[10px] uppercase">FAQs</span>
                                    <span className="font-display text-base font-bold">{gig.faqs.length} items</span>
                                </div>
                                <div>
                                    <span className="text-muted-foreground block text-[10px] uppercase">Requirements</span>
                                    <span className="font-display text-base font-bold">{gig.requirements_count} questions</span>
                                </div>
                            </div>

                            {gig.description_text && (
                                <div className="space-y-1">
                                    <p className="font-semibold">Description Preview</p>
                                    <p className="text-muted-foreground line-clamp-4 leading-relaxed">{gig.description_text}</p>
                                </div>
                            )}

                            {gig.tags.length > 0 && (
                                <div className="space-y-1.5">
                                    <p className="font-semibold">Search Keywords &amp; Tags</p>
                                    <div className="flex flex-wrap gap-1.5">
                                        {gig.tags.map((tag) => (
                                            <Badge key={tag} variant="secondary" className="text-[11px]">
                                                #{tag}
                                            </Badge>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {gig.extras.length > 0 && (
                                <div className="space-y-1.5">
                                    <p className="font-semibold">Active Gig Extras ({gig.extras.length})</p>
                                    <div className="space-y-1">
                                        {gig.extras.map((ex) => (
                                            <div key={ex.id} className="flex items-center justify-between rounded-lg border px-2.5 py-1.5">
                                                <span>{ex.title}</span>
                                                <span className="font-mono font-semibold">+${Math.round(ex.price_cents / 100)}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-6">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center justify-between text-base">
                                <span>Recent Orders &amp; Client Reviews</span>
                                <Button variant="ghost" size="sm" className="h-7 text-xs" asChild>
                                    <Link href={route('seller.orders.index')}>
                                        All Orders <ArrowRight className="size-3.5" />
                                    </Link>
                                </Button>
                            </CardTitle>
                            <CardDescription className="text-xs">Latest buyer orders and verified reviews specifically for this gig.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 text-xs">
                            {recentOrders.length === 0 ? (
                                <p className="text-muted-foreground rounded-xl border p-4 text-center">
                                    No individual order records logged yet for this gig.
                                </p>
                            ) : (
                                <div className="space-y-2">
                                    {recentOrders.slice(0, 4).map((ord) => (
                                        <Link
                                            key={ord.id}
                                            href={route('orders.show', ord.id)}
                                            className="hover:bg-muted/50 flex items-center justify-between rounded-xl border p-3 transition-colors"
                                        >
                                            <div>
                                                <div className="flex items-center gap-2">
                                                    <span className="font-mono font-bold">{ord.order_number}</span>
                                                    <Badge variant="outline" className="text-[10px]">
                                                        {ord.status_label}
                                                    </Badge>
                                                </div>
                                                <p className="text-muted-foreground mt-0.5">
                                                    {ord.buyer.name} · {ord.package_name} ({ord.package_tier})
                                                </p>
                                            </div>
                                            <span className="font-mono font-bold text-emerald-600 dark:text-emerald-400">
                                                ${Math.round(ord.seller_net_cents / 100)}
                                            </span>
                                        </Link>
                                    ))}
                                </div>
                            )}

                            {recentReviews.length > 0 && (
                                <div className="space-y-2 border-t pt-3">
                                    <p className="font-semibold">Latest Buyer Feedback</p>
                                    {recentReviews.slice(0, 3).map((rev) => (
                                        <div key={rev.id} className="rounded-xl border p-3">
                                            <div className="flex items-center justify-between">
                                                <span className="font-semibold">{rev.reviewer_name}</span>
                                                <span className="inline-flex items-center gap-1 font-bold text-amber-500">
                                                    <Star className="size-3.5 fill-amber-500" /> {rev.overall_rating.toFixed(1)}
                                                </span>
                                            </div>
                                            <p className="text-muted-foreground mt-1 line-clamp-2">{rev.comment}</p>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
