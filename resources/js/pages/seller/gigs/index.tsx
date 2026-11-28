import { DeltaBadge, GigPerformanceChart, GigSparkline, type SparklinePoint, type TimeSeriesPayload } from '@/components/gigs/gig-performance-chart';
import { Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import type { GigStatusValue } from '@/types/gig';
import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    BarChart3,
    Bot,
    DollarSign,
    Edit3,
    Eye,
    LayoutGrid,
    List,
    MousePointerClick,
    Package,
    Pause,
    Play,
    Plus,
    ShoppingBag,
    Sparkles,
    Trash2,
    TrendingUp,
} from 'lucide-react';
import { motion } from 'motion/react';
import { useState } from 'react';

interface GigListItem {
    id: number;
    title: string;
    slug: string;
    status: GigStatusValue;
    status_label: string;
    rejection_reason: string | null;
    current_step: number;
    completed_steps: number[];
    category: string | null;
    subcategory: string | null;
    min_price_cents: number | null;
    cover_url: string | null;
    impressions_count: number;
    clicks_count: number;
    orders_count: number;
    saves_count?: number;
    ctr_percent?: number;
    cvr_percent?: number;
    active_queue_count?: number;
    completed_orders_count?: number;
    cancelled_orders_count?: number;
    cancellation_rate?: number;
    revenue_cents?: number;
    ranking_score?: number;
    tier_label?: string;
    is_featured?: boolean;
    sparkline?: SparklinePoint[];
}

interface PortfolioSummary {
    total_impressions: number;
    total_clicks: number;
    total_orders: number;
    total_saves: number;
    active_queue_count: number;
    total_revenue_cents: number;
    overall_ctr_percent: number;
    overall_cvr_percent: number;
    avg_ranking_score: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Seller Studio', href: '/dashboard' },
    { title: 'My Gigs & Performance', href: '/seller/gigs' },
];

const tabs: { key: string; label: string }[] = [
    { key: 'all', label: 'All' },
    { key: 'active', label: 'Active' },
    { key: 'pending_review', label: 'In Review' },
    { key: 'draft', label: 'Drafts' },
    { key: 'requires_modification', label: 'Needs Changes' },
    { key: 'paused', label: 'Paused' },
    { key: 'rejected', label: 'Rejected' },
];

function statusStyle(status: GigStatusValue): string {
    switch (status) {
        case 'active':
            return 'bg-emerald-600 text-white';
        case 'pending_review':
            return 'bg-amber-500 text-white';
        case 'requires_modification':
        case 'rejected':
            return 'bg-destructive text-white';
        case 'paused':
            return 'bg-slate-600 text-white';
        default:
            return 'bg-secondary text-secondary-foreground';
    }
}

export default function MyGigs({
    gigs,
    counts,
    activeFilter,
    activeRange = 30,
    portfolioSummary,
    portfolioSeries,
    gigLimit,
}: {
    gigs: GigListItem[];
    counts: Record<string, number>;
    activeFilter: string;
    activeRange?: number;
    portfolioSummary?: PortfolioSummary;
    portfolioSeries?: TimeSeriesPayload;
    gigLimit: { used: number; max: number; level: string };
}) {
    const canCreate = gigLimit.used < gigLimit.max;
    const [viewMode, setViewMode] = useState<'table' | 'grid'>('table');
    const [showGraph, setShowGraph] = useState<boolean>(true);

    const handleRangeChange = (nextRange: number) => {
        router.get(
            route('seller.gigs.index'),
            {
                ...(activeFilter !== 'all' ? { status: activeFilter } : {}),
                range: nextRange,
            },
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="My Gigs & Marketplace Performance" />

            <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
                {/* Top Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">My Gigs &amp; Performance Studio</h1>
                            <Badge variant="outline">
                                {gigLimit.used} / {gigLimit.max} slots ({gigLimit.level})
                            </Badge>
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Monitor real-time marketplace impressions, click-through velocity, conversion rates, and graphical performance trends.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => setShowGraph((v) => !v)}>
                            <TrendingUp className="size-4" />
                            {showGraph ? 'Hide Graph' : 'Show Graph'}
                        </Button>
                        <Button asChild variant="outline" size="sm" className="border-indigo-500/40 text-indigo-600 hover:bg-indigo-500/10 dark:text-indigo-300">
                            <Link href={route('seller.ai-gigs.index')}>
                                <Bot className="size-4" /> AI Gig Architect
                            </Link>
                        </Button>
                        <Button asChild disabled={!canCreate} className="bg-brand-600 hover:bg-brand-700 shadow-glow text-white">
                            <Link href={route('seller.gigs.create')}>
                                <Plus className="size-4" /> Create a New Gig
                            </Link>
                        </Button>
                    </div>
                </div>

                {/* Portfolio KPI Strip */}
                {portfolioSummary && (
                    <div className="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
                        <Card>
                            <CardContent className="flex items-center justify-between p-4">
                                <div>
                                    <div className="flex items-center gap-2">
                                        <p className="text-muted-foreground text-xs font-medium uppercase">Total Impressions</p>
                                        {portfolioSeries && <DeltaBadge value={portfolioSeries.deltas.impressions_pct} />}
                                    </div>
                                    <p className="font-display mt-1 text-2xl font-bold">{portfolioSummary.total_impressions.toLocaleString()}</p>
                                    <p className="text-muted-foreground mt-0.5 text-xs">
                                        Avg Rank Score:{' '}
                                        <span className="text-foreground font-semibold">{portfolioSummary.avg_ranking_score.toFixed(1)}/100</span>
                                    </p>
                                </div>
                                <div className="bg-brand-500/10 text-brand-600 dark:text-brand-400 flex size-10 items-center justify-center rounded-xl">
                                    <Eye className="size-5" />
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardContent className="flex items-center justify-between p-4">
                                <div>
                                    <div className="flex items-center gap-2">
                                        <p className="text-muted-foreground text-xs font-medium uppercase">Clicks &amp; CTR</p>
                                        {portfolioSeries && <DeltaBadge value={portfolioSeries.deltas.clicks_pct} />}
                                    </div>
                                    <p className="font-display mt-1 text-2xl font-bold">
                                        {portfolioSummary.total_clicks.toLocaleString()}{' '}
                                        <span className="text-brand-600 dark:text-brand-400 text-sm font-semibold">
                                            ({portfolioSummary.overall_ctr_percent}% CTR)
                                        </span>
                                    </p>
                                    <p className="text-muted-foreground mt-0.5 text-xs">
                                        {portfolioSummary.total_saves.toLocaleString()} buyer bookmarks
                                    </p>
                                </div>
                                <div className="flex size-10 items-center justify-center rounded-xl bg-sky-500/10 text-sky-600 dark:text-sky-400">
                                    <MousePointerClick className="size-5" />
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardContent className="flex items-center justify-between p-4">
                                <div>
                                    <div className="flex items-center gap-2">
                                        <p className="text-muted-foreground text-xs font-medium uppercase">Orders &amp; Conversion</p>
                                        {portfolioSeries && <DeltaBadge value={portfolioSeries.deltas.orders_pct} />}
                                    </div>
                                    <p className="font-display mt-1 text-2xl font-bold">
                                        {portfolioSummary.total_orders.toLocaleString()}{' '}
                                        <span className="text-sm font-semibold text-emerald-600 dark:text-emerald-400">
                                            ({portfolioSummary.overall_cvr_percent}% CVR)
                                        </span>
                                    </p>
                                    <p className="text-muted-foreground mt-0.5 text-xs">
                                        Active Queue:{' '}
                                        <span className="text-foreground font-semibold">{portfolioSummary.active_queue_count} orders</span>
                                    </p>
                                </div>
                                <div className="flex size-10 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                                    <ShoppingBag className="size-5" />
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardContent className="flex items-center justify-between p-4">
                                <div>
                                    <div className="flex items-center gap-2">
                                        <p className="text-muted-foreground text-xs font-medium uppercase">Gig Net Revenue</p>
                                        {portfolioSeries && <DeltaBadge value={portfolioSeries.deltas.revenue_pct} />}
                                    </div>
                                    <p className="font-display mt-1 text-2xl font-bold">
                                        ${Math.round(portfolioSummary.total_revenue_cents / 100).toLocaleString()}
                                    </p>
                                    <p className="text-muted-foreground mt-0.5 text-xs">Escrow-protected net earnings</p>
                                </div>
                                <div className="flex size-10 items-center justify-center rounded-xl bg-pink-500/10 text-pink-600 dark:text-pink-400">
                                    <DollarSign className="size-5" />
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Interactive Graphical Time-Series Chart */}
                {showGraph && portfolioSeries && (
                    <GigPerformanceChart
                        title="Portfolio Marketplace Performance Graph"
                        description="Interactive time-series telemetry across all your gigs. Click or hover any day to inspect Impressions, Clicks, CTR %, Orders, and Revenue."
                        series={portfolioSeries}
                        activeRange={activeRange}
                        onRangeChange={handleRangeChange}
                    />
                )}

                {/* Filter Tabs + View Mode Switcher */}
                <div className="flex flex-col justify-between gap-3 border-b pb-3 sm:flex-row sm:items-center">
                    <div className="touch-scroll-x no-scrollbar flex items-center gap-1.5">
                        {tabs.map((tab) => {
                            const active = activeFilter === tab.key;
                            return (
                                <Link
                                    key={tab.key}
                                    href={
                                        tab.key === 'all'
                                            ? route('seller.gigs.index', { range: activeRange })
                                            : route('seller.gigs.index', { status: tab.key, range: activeRange })
                                    }
                                    preserveScroll
                                    className={cn(
                                        'relative shrink-0 rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors',
                                        active ? 'text-foreground' : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {active && (
                                        <motion.span
                                            layoutId="seller-gigs-tab"
                                            transition={spring.snappy}
                                            className="bg-muted ring-border absolute inset-0 -z-10 rounded-lg ring-1"
                                        />
                                    )}
                                    {tab.label} ({counts[tab.key] ?? 0})
                                </Link>
                            );
                        })}
                    </div>

                    <div className="bg-muted inline-flex self-start rounded-lg p-0.5 sm:self-auto">
                        <button
                            type="button"
                            onClick={() => setViewMode('table')}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold transition',
                                viewMode === 'table' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <List className="size-3.5" /> Performance Table
                        </button>
                        <button
                            type="button"
                            onClick={() => setViewMode('grid')}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold transition',
                                viewMode === 'grid' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <LayoutGrid className="size-3.5" /> Card Grid
                        </button>
                    </div>
                </div>

                {gigs.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center justify-center py-14 text-center">
                            <Package className="text-muted-foreground/50 mb-3 size-10" />
                            <p className="font-semibold">No gigs in this view yet</p>
                            <p className="text-muted-foreground mt-1 max-w-md text-sm">
                                Launch the 6-step Gig Wizard to publish your first service with packages, FAQs, requirements, and gallery media.
                            </p>
                            {canCreate && (
                                <Button asChild className="bg-brand-600 hover:bg-brand-700 mt-4 text-white">
                                    <Link href={route('seller.gigs.create')}>
                                        <Plus className="size-4" /> Create Your First Gig
                                    </Link>
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                ) : viewMode === 'table' ? (
                    /* Fiverr-Style Performance Table View */
                    <Card className="overflow-hidden">
                        <div className="touch-scroll-x">
                            <table className="w-full min-w-[920px] text-left text-xs">
                                <thead className="bg-muted/50 text-muted-foreground border-b text-[11px] font-semibold uppercase">
                                    <tr>
                                        <th className="px-4 py-3">Gig</th>
                                        <th className="px-3 py-3 text-right">Impressions</th>
                                        <th className="px-3 py-3 text-right">Clicks</th>
                                        <th className="px-3 py-3 text-right">CTR</th>
                                        <th className="px-3 py-3 text-right">Orders (Queue)</th>
                                        <th className="px-3 py-3 text-right">CVR</th>
                                        <th className="px-3 py-3 text-right">Cancel %</th>
                                        <th className="px-3 py-3 text-right">Net Revenue</th>
                                        <th className="px-3 py-3 text-center">14d Trend</th>
                                        <th className="px-3 py-3 text-center">Rank</th>
                                        <th className="px-4 py-3 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {gigs.map((gig) => (
                                        <tr key={gig.id} className="hover:bg-muted/30 transition-colors">
                                            <td className="max-w-xs px-4 py-3.5">
                                                <div className="flex items-center gap-3">
                                                    <div className="bg-muted relative aspect-[1280/769] w-16 shrink-0 overflow-hidden rounded-lg border">
                                                        {gig.cover_url ? (
                                                            <img src={gig.cover_url} alt={gig.title} className="size-full object-cover" />
                                                        ) : (
                                                            <div className="text-muted-foreground flex size-full items-center justify-center text-[10px]">
                                                                Step {gig.current_step}
                                                            </div>
                                                        )}
                                                    </div>
                                                    <div className="min-w-0 space-y-1">
                                                        <Link
                                                            href={route('seller.gigs.stats', gig.id)}
                                                            className="hover:text-brand-600 dark:hover:text-brand-400 line-clamp-1 font-semibold transition-colors"
                                                        >
                                                            {gig.title}
                                                        </Link>
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <Badge className={cn('px-1.5 py-0 text-[10px]', statusStyle(gig.status))}>
                                                                {gig.status_label}
                                                            </Badge>
                                                            {gig.is_featured && (
                                                                <Badge className="from-brand-600 bg-gradient-to-r to-cyan-500 px-1.5 py-0 text-[10px] text-white">
                                                                    <Sparkles className="mr-0.5 size-2.5" /> Choice
                                                                </Badge>
                                                            )}
                                                            {gig.min_price_cents && (
                                                                <span className="text-muted-foreground font-mono text-[11px]">
                                                                    From ${Math.round(gig.min_price_cents / 100)}
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="px-3 py-3.5 text-right font-mono font-semibold">
                                                {gig.impressions_count.toLocaleString()}
                                            </td>
                                            <td className="px-3 py-3.5 text-right font-mono font-semibold">{gig.clicks_count.toLocaleString()}</td>
                                            <td className="px-3 py-3.5 text-right">
                                                <Badge variant="secondary" className="font-mono text-[11px]">
                                                    {(gig.ctr_percent ?? 0).toFixed(1)}%
                                                </Badge>
                                            </td>
                                            <td className="px-3 py-3.5 text-right font-mono">
                                                <span className="font-semibold">{gig.orders_count}</span>
                                                {(gig.active_queue_count ?? 0) > 0 && (
                                                    <span className="text-brand-600 dark:text-brand-400 ml-1 text-[11px]">
                                                        ({gig.active_queue_count} active)
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-3 py-3.5 text-right">
                                                <Badge variant="outline" className="font-mono text-[11px]">
                                                    {(gig.cvr_percent ?? 0).toFixed(1)}%
                                                </Badge>
                                            </td>
                                            <td className="text-muted-foreground px-3 py-3.5 text-right font-mono">
                                                {(gig.cancellation_rate ?? 0).toFixed(1)}%
                                            </td>
                                            <td className="px-3 py-3.5 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">
                                                ${Math.round((gig.revenue_cents ?? 0) / 100).toLocaleString()}
                                            </td>
                                            <td className="px-3 py-3.5 text-center">
                                                {gig.sparkline && <GigSparkline points={gig.sparkline} metric="impressions" />}
                                            </td>
                                            <td className="px-3 py-3.5 text-center">
                                                {typeof gig.ranking_score === 'number' && (
                                                    <Link
                                                        href={route('seller.gigs.stats', gig.id)}
                                                        className="bg-brand-500/10 text-brand-700 dark:text-brand-300 inline-flex items-center rounded-full px-2 py-0.5 font-mono text-[11px] font-bold hover:underline"
                                                    >
                                                        {gig.ranking_score.toFixed(0)}/100
                                                    </Link>
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    <Button
                                                        size="sm"
                                                        variant="default"
                                                        className="bg-brand-600 hover:bg-brand-700 h-7 px-2.5 text-[11px] text-white"
                                                        asChild
                                                    >
                                                        <Link href={route('seller.gigs.stats', gig.id)}>
                                                            <BarChart3 className="size-3.5" /> Performance
                                                        </Link>
                                                    </Button>
                                                    <Button size="sm" variant="outline" className="h-7 px-2 text-[11px]" asChild>
                                                        <Link href={route('seller.gigs.edit', gig.id)}>
                                                            <Edit3 className="size-3.5" />
                                                        </Link>
                                                    </Button>
                                                    <Button size="sm" variant="ghost" className="h-7 px-2" asChild title="Buyer Preview">
                                                        <Link href={route('seller.gigs.preview', gig.id)}>
                                                            <Eye className="size-3.5" />
                                                        </Link>
                                                    </Button>
                                                    {(gig.status === 'active' || gig.status === 'paused') && (
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            className="h-7 px-2"
                                                            title={gig.status === 'active' ? 'Pause Gig' : 'Activate Gig'}
                                                            onClick={() =>
                                                                router.patch(route('seller.gigs.toggle-pause', gig.id), {}, { preserveScroll: true })
                                                            }
                                                        >
                                                            {gig.status === 'active' ? <Pause className="size-3.5" /> : <Play className="size-3.5" />}
                                                        </Button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                ) : (
                    /* Enhanced Visual Card Grid View */
                    <Stagger gap={0.05} onView={false} className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {gigs.map((gig) => (
                            <StaggerItem key={gig.id}>
                                <Card className="border-border/70 flex h-full flex-col overflow-hidden">
                                    <div className="bg-muted relative aspect-[1280/769]">
                                        {gig.cover_url ? (
                                            <img src={gig.cover_url} alt={gig.title} className="size-full object-cover" />
                                        ) : (
                                            <div className="text-muted-foreground flex size-full items-center justify-center text-xs">
                                                No cover uploaded yet (Step {gig.current_step}/6)
                                            </div>
                                        )}
                                        <Badge className={cn('absolute top-3 left-3', statusStyle(gig.status))}>{gig.status_label}</Badge>
                                        {typeof gig.ranking_score === 'number' && (
                                            <Link
                                                href={route('seller.gigs.stats', gig.id)}
                                                className="absolute top-3 right-3 rounded-full bg-black/65 px-2.5 py-0.5 font-mono text-[11px] font-semibold text-white backdrop-blur-md transition hover:bg-black/80"
                                            >
                                                Rank {gig.ranking_score.toFixed(0)}/100
                                            </Link>
                                        )}
                                    </div>

                                    <CardContent className="flex flex-1 flex-col justify-between gap-4 p-4">
                                        <div className="space-y-2.5">
                                            <div className="flex items-center justify-between gap-2">
                                                {gig.category && (
                                                    <p className="text-muted-foreground truncate text-xs">
                                                        {gig.category} {gig.subcategory ? `> ${gig.subcategory}` : ''}
                                                    </p>
                                                )}
                                                <span className="font-display shrink-0 text-sm font-bold">
                                                    {gig.min_price_cents ? `From $${Math.round(gig.min_price_cents / 100)}` : 'Draft'}
                                                </span>
                                            </div>

                                            <Link
                                                href={route('seller.gigs.stats', gig.id)}
                                                className="hover:text-brand-600 dark:hover:text-brand-400 line-clamp-2 block leading-snug font-semibold transition-colors"
                                            >
                                                {gig.title}
                                            </Link>

                                            {gig.rejection_reason && (
                                                <div className="text-destructive flex items-start gap-1.5 text-xs">
                                                    <AlertCircle className="mt-0.5 size-3.5 shrink-0" />
                                                    <span>{gig.rejection_reason}</span>
                                                </div>
                                            )}

                                            {/* 4-Metric Telemetry Grid */}
                                            <div className="bg-muted/40 grid grid-cols-2 gap-2 rounded-xl border p-2.5 text-xs">
                                                <div>
                                                    <span className="text-muted-foreground block text-[10px] uppercase">Impressions</span>
                                                    <span className="font-mono font-bold">{gig.impressions_count.toLocaleString()}</span>
                                                </div>
                                                <div>
                                                    <span className="text-muted-foreground block text-[10px] uppercase">Clicks (CTR)</span>
                                                    <span className="font-mono font-bold">
                                                        {gig.clicks_count.toLocaleString()} ({(gig.ctr_percent ?? 0).toFixed(1)}%)
                                                    </span>
                                                </div>
                                                <div>
                                                    <span className="text-muted-foreground block text-[10px] uppercase">Orders (CVR)</span>
                                                    <span className="font-mono font-bold">
                                                        {gig.orders_count} ({(gig.cvr_percent ?? 0).toFixed(1)}%)
                                                    </span>
                                                </div>
                                                <div>
                                                    <span className="text-muted-foreground block text-[10px] uppercase">Net Revenue</span>
                                                    <span className="font-mono font-bold text-emerald-600 dark:text-emerald-400">
                                                        ${Math.round((gig.revenue_cents ?? 0) / 100).toLocaleString()}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>

                                        <div className="space-y-3 border-t pt-3">
                                            {gig.sparkline && (
                                                <div className="flex items-center justify-between text-xs">
                                                    <span className="text-muted-foreground text-[11px]">14-day impression trend</span>
                                                    <GigSparkline points={gig.sparkline} metric="impressions" />
                                                </div>
                                            )}

                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <Button size="sm" className="bg-brand-600 hover:bg-brand-700 flex-1 text-white" asChild>
                                                    <Link href={route('seller.gigs.stats', gig.id)}>
                                                        <BarChart3 className="size-3.5" /> Performance
                                                    </Link>
                                                </Button>

                                                <Button size="sm" variant="outline" asChild>
                                                    <Link href={route('seller.gigs.edit', gig.id)}>
                                                        <Edit3 className="size-3.5" /> Edit
                                                    </Link>
                                                </Button>

                                                <Button size="sm" variant="ghost" asChild title="Buyer Preview">
                                                    <Link href={route('seller.gigs.preview', gig.id)}>
                                                        <Eye className="size-4" />
                                                    </Link>
                                                </Button>

                                                {(gig.status === 'active' || gig.status === 'paused') && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        title={gig.status === 'active' ? 'Pause Gig' : 'Activate Gig'}
                                                        onClick={() =>
                                                            router.patch(route('seller.gigs.toggle-pause', gig.id), {}, { preserveScroll: true })
                                                        }
                                                    >
                                                        {gig.status === 'active' ? <Pause className="size-4" /> : <Play className="size-4" />}
                                                    </Button>
                                                )}

                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    className="text-destructive"
                                                    title="Delete Gig"
                                                    onClick={() => {
                                                        if (confirm('Delete this gig?')) {
                                                            router.delete(route('seller.gigs.destroy', gig.id), { preserveScroll: true });
                                                        }
                                                    }}
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            </StaggerItem>
                        ))}
                    </Stagger>
                )}
            </div>
        </AppLayout>
    );
}
