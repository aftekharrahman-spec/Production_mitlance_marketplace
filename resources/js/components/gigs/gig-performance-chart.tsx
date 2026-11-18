import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { ArrowDownRight, ArrowUpRight, BarChart3, LineChart, Minus, TrendingUp } from 'lucide-react';
import { useId, useMemo, useState } from 'react';

export interface DailySeriesPoint {
    date: string;
    label: string;
    impressions: number;
    clicks: number;
    orders: number;
    saves: number;
    revenue_cents: number;
    ctr_percent: number;
    cvr_percent: number;
}

export interface TimeSeriesPayload {
    range_days: number;
    points: DailySeriesPoint[];
    totals: {
        impressions: number;
        clicks: number;
        orders: number;
        saves: number;
        revenue_cents: number;
        ctr_percent: number;
        cvr_percent: number;
    };
    deltas: {
        impressions_pct: number;
        clicks_pct: number;
        orders_pct: number;
        revenue_pct: number;
    };
}

export interface SparklinePoint {
    date: string;
    label: string;
    impressions: number;
    clicks: number;
    orders: number;
}

export type ChartMetricKey = 'impressions' | 'clicks' | 'orders' | 'ctr_percent' | 'revenue_cents';

const METRICS: {
    key: ChartMetricKey;
    label: string;
    shortLabel: string;
    stroke: string;
    fillStart: string;
    fillEnd: string;
    format: (v: number) => string;
}[] = [
    {
        key: 'impressions',
        label: 'Impressions',
        shortLabel: 'Impr.',
        stroke: '#6366f1',
        fillStart: 'rgba(99, 102, 241, 0.32)',
        fillEnd: 'rgba(99, 102, 241, 0.0)',
        format: (v) => Math.round(v).toLocaleString(),
    },
    {
        key: 'clicks',
        label: 'Clicks',
        shortLabel: 'Clicks',
        stroke: '#0ea5e9',
        fillStart: 'rgba(14, 165, 233, 0.32)',
        fillEnd: 'rgba(14, 165, 233, 0.0)',
        format: (v) => Math.round(v).toLocaleString(),
    },
    {
        key: 'ctr_percent',
        label: 'Click-Through Rate (CTR %)',
        shortLabel: 'CTR %',
        stroke: '#f59e0b',
        fillStart: 'rgba(245, 158, 11, 0.30)',
        fillEnd: 'rgba(245, 158, 11, 0.0)',
        format: (v) => `${v.toFixed(2)}%`,
    },
    {
        key: 'orders',
        label: 'Orders Placed',
        shortLabel: 'Orders',
        stroke: '#10b981',
        fillStart: 'rgba(16, 185, 129, 0.32)',
        fillEnd: 'rgba(16, 185, 129, 0.0)',
        format: (v) => Math.round(v).toLocaleString(),
    },
    {
        key: 'revenue_cents',
        label: 'Net Revenue ($)',
        shortLabel: 'Revenue',
        stroke: '#ec4899',
        fillStart: 'rgba(236, 72, 153, 0.30)',
        fillEnd: 'rgba(236, 72, 153, 0.0)',
        format: (v) => `$${(v / 100).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`,
    },
];

export function DeltaBadge({ value, suffix = '%' }: { value: number; suffix?: string }) {
    if (Math.abs(value) < 0.1) {
        return (
            <span className="text-muted-foreground inline-flex items-center gap-0.5 text-[11px] font-medium">
                <Minus className="size-3" /> 0{suffix}
            </span>
        );
    }

    const positive = value > 0;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 text-[10px] font-semibold',
                positive ? 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-400' : 'bg-rose-500/12 text-rose-600 dark:text-rose-400',
            )}
        >
            {positive ? <ArrowUpRight className="size-3" /> : <ArrowDownRight className="size-3" />}
            {positive ? '+' : ''}
            {value.toFixed(1)}
            {suffix}
        </span>
    );
}

export function GigSparkline({
    points,
    metric = 'impressions',
    className,
}: {
    points: SparklinePoint[];
    metric?: 'impressions' | 'clicks' | 'orders';
    className?: string;
}) {
    const gradId = useId();
    const width = 120;
    const height = 34;

    const { linePath, areaPath, lastValue } = useMemo(() => {
        if (!points || points.length === 0) {
            return { linePath: '', areaPath: '', lastValue: 0 };
        }
        const values = points.map((p) => p[metric]);
        const maxVal = Math.max(1, ...values);
        const minVal = Math.min(0, ...values);
        const span = Math.max(1, maxVal - minVal);

        const coords = values.map((val, idx) => {
            const x = points.length === 1 ? width / 2 : (idx / (points.length - 1)) * (width - 6) + 3;
            const y = height - 4 - ((val - minVal) / span) * (height - 8);
            return { x, y };
        });

        const dLine = coords.map((pt, i) => `${i === 0 ? 'M' : 'L'}${pt.x.toFixed(1)},${pt.y.toFixed(1)}`).join(' ');
        const firstX = coords[0]?.x ?? 3;
        const lastX = coords.at(-1)?.x ?? width - 3;
        const dArea = `${dLine} L${lastX.toFixed(1)},${height} L${firstX.toFixed(1)},${height} Z`;

        return {
            linePath: dLine,
            areaPath: dArea,
            lastValue: values.at(-1) ?? 0,
        };
    }, [points, metric]);

    return (
        <div className={cn('inline-flex items-center gap-2', className)}>
            <svg viewBox={`0 0 ${width} ${height}`} className="h-8 w-24 overflow-visible">
                <defs>
                    <linearGradient id={gradId} x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stopColor="#6366f1" stopOpacity="0.32" />
                        <stop offset="100%" stopColor="#6366f1" stopOpacity="0.0" />
                    </linearGradient>
                </defs>
                {areaPath && <path d={areaPath} fill={`url(#${gradId})`} />}
                {linePath && <path d={linePath} fill="none" stroke="#6366f1" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />}
            </svg>
            <span className="sr-only">{lastValue}</span>
        </div>
    );
}

export function GigPerformanceChart({
    title = 'Marketplace Performance Graph',
    description = 'Daily impressions, click-through velocity, orders, and net revenue over time.',
    series,
    activeRange,
    onRangeChange,
}: {
    title?: string;
    description?: string;
    series: TimeSeriesPayload;
    activeRange: number;
    onRangeChange: (range: number) => void;
}) {
    const gradientId = useId();
    const [activeMetric, setActiveMetric] = useState<ChartMetricKey>('impressions');
    const [chartStyle, setChartStyle] = useState<'area' | 'bar'>('area');
    const [hoverIndex, setHoverIndex] = useState<number | null>(null);

    const metricConfig = METRICS.find((m) => m.key === activeMetric) ?? METRICS[0];
    const points = useMemo(() => series.points ?? [], [series.points]);

    const svgWidth = 860;
    const svgHeight = 250;
    const padLeft = 48;
    const padRight = 18;
    const padTop = 18;
    const padBottom = 34;
    const plotWidth = svgWidth - padLeft - padRight;
    const plotHeight = svgHeight - padTop - padBottom;

    const { coords, maxVal, linePath, areaPath, yTicks } = useMemo(() => {
        const vals = points.map((p) => Number(p[activeMetric] ?? 0));
        const rawMax = Math.max(0, ...vals);
        const computedMax = rawMax <= 0 ? 10 : rawMax * 1.12;

        const mapped = points.map((pt, idx) => {
            const val = Number(pt[activeMetric] ?? 0);
            const x = points.length <= 1 ? padLeft + plotWidth / 2 : padLeft + (idx / (points.length - 1)) * plotWidth;
            const y = padTop + plotHeight - (val / computedMax) * plotHeight;
            return { x, y, val, point: pt };
        });

        const dLine = mapped.map((c, i) => `${i === 0 ? 'M' : 'L'}${c.x.toFixed(1)},${c.y.toFixed(1)}`).join(' ');
        const firstX = mapped[0]?.x ?? padLeft;
        const lastX = mapped.at(-1)?.x ?? padLeft + plotWidth;
        const dArea = mapped.length > 0 ? `${dLine} L${lastX.toFixed(1)},${padTop + plotHeight} L${firstX.toFixed(1)},${padTop + plotHeight} Z` : '';

        const ticks = [0, 0.25, 0.5, 0.75, 1].map((ratio) => ({
            value: computedMax * ratio,
            y: padTop + plotHeight - ratio * plotHeight,
        }));

        return {
            coords: mapped,
            maxVal: computedMax,
            linePath: dLine,
            areaPath: dArea,
            yTicks: ticks,
        };
    }, [points, activeMetric, plotWidth, plotHeight]);

    const hovered = hoverIndex !== null && coords[hoverIndex] ? coords[hoverIndex] : (coords.at(-1) ?? null);

    return (
        <Card className="border-border/80 overflow-hidden">
            <CardHeader className="border-b pb-4">
                <div className="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
                    <div>
                        <CardTitle className="flex items-center gap-2 text-base sm:text-lg">
                            <TrendingUp className="text-brand-600 dark:text-brand-400 size-5" />
                            {title}
                        </CardTitle>
                        <CardDescription className="text-xs sm:text-sm">{description}</CardDescription>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <div className="bg-muted inline-flex rounded-lg p-0.5">
                            <button
                                type="button"
                                onClick={() => setChartStyle('area')}
                                className={cn(
                                    'inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-semibold transition',
                                    chartStyle === 'area' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <LineChart className="size-3.5" /> Area
                            </button>
                            <button
                                type="button"
                                onClick={() => setChartStyle('bar')}
                                className={cn(
                                    'inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-semibold transition',
                                    chartStyle === 'bar' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <BarChart3 className="size-3.5" /> Bars
                            </button>
                        </div>

                        <div className="bg-muted inline-flex rounded-lg p-0.5">
                            {[
                                { days: 7, label: '7D' },
                                { days: 30, label: '30D' },
                                { days: 90, label: '90D' },
                            ].map((r) => (
                                <Button
                                    key={r.days}
                                    type="button"
                                    size="sm"
                                    variant={activeRange === r.days ? 'default' : 'ghost'}
                                    onClick={() => onRangeChange(r.days)}
                                    className={cn('h-7 px-2.5 text-xs', activeRange === r.days && 'bg-brand-600 hover:bg-brand-700 text-white')}
                                >
                                    {r.label}
                                </Button>
                            ))}
                        </div>
                    </div>
                </div>

                {/* Metric Selector Tabs */}
                <div className="touch-scroll-x no-scrollbar mt-3 flex items-center gap-2 pt-1">
                    {METRICS.map((m) => {
                        const isActive = m.key === activeMetric;
                        const summaryValue =
                            m.key === 'impressions'
                                ? m.format(series.totals.impressions)
                                : m.key === 'clicks'
                                  ? m.format(series.totals.clicks)
                                  : m.key === 'ctr_percent'
                                    ? m.format(series.totals.ctr_percent)
                                    : m.key === 'orders'
                                      ? m.format(series.totals.orders)
                                      : m.format(series.totals.revenue_cents);

                        return (
                            <button
                                key={m.key}
                                type="button"
                                onClick={() => setActiveMetric(m.key)}
                                className={cn(
                                    'flex shrink-0 items-center gap-2 rounded-xl border px-3 py-2 text-left text-xs transition',
                                    isActive
                                        ? 'border-brand-500/50 bg-brand-500/[0.06] text-foreground shadow-xs'
                                        : 'border-border/60 bg-background/60 text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <span className="size-2.5 rounded-full" style={{ backgroundColor: m.stroke }} />
                                <span className="font-medium">{m.shortLabel}:</span>
                                <span className="font-display font-bold">{summaryValue}</span>
                            </button>
                        );
                    })}
                </div>
            </CardHeader>

            <CardContent className="p-4 sm:p-6">
                {/* Live Hover Inspector Strip */}
                {hovered && (
                    <div className="bg-muted/40 mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border px-3.5 py-2.5 text-xs">
                        <div className="flex items-center gap-2">
                            <Badge variant="secondary" className="font-mono text-[11px]">
                                {hovered.point.label} ({hovered.point.date})
                            </Badge>
                            <span className="font-semibold" style={{ color: metricConfig.stroke }}>
                                {metricConfig.label}: {metricConfig.format(hovered.val)}
                            </span>
                        </div>
                        <div className="text-muted-foreground flex flex-wrap items-center gap-3 text-[11px]">
                            <span>
                                Impr: <strong className="text-foreground">{hovered.point.impressions.toLocaleString()}</strong>
                            </span>
                            <span>
                                Clicks: <strong className="text-foreground">{hovered.point.clicks.toLocaleString()}</strong> (
                                {hovered.point.ctr_percent}% CTR)
                            </span>
                            <span>
                                Orders: <strong className="text-foreground">{hovered.point.orders}</strong> ({hovered.point.cvr_percent}% CVR)
                            </span>
                            <span>
                                Net Rev: <strong className="text-foreground">${(hovered.point.revenue_cents / 100).toFixed(0)}</strong>
                            </span>
                        </div>
                    </div>
                )}

                {/* SVG Graphical Canvas */}
                <div className="relative w-full overflow-hidden">
                    <svg
                        viewBox={`0 0 ${svgWidth} ${svgHeight}`}
                        className="h-56 w-full select-none sm:h-64"
                        onMouseLeave={() => setHoverIndex(null)}
                    >
                        <defs>
                            <linearGradient id={gradientId} x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stopColor={metricConfig.stroke} stopOpacity="0.34" />
                                <stop offset="100%" stopColor={metricConfig.stroke} stopOpacity="0.0" />
                            </linearGradient>
                        </defs>

                        {/* Horizontal Grid Lines & Y-Axis Labels */}
                        {yTicks.map((tick, idx) => (
                            <g key={idx}>
                                <line
                                    x1={padLeft}
                                    y1={tick.y}
                                    x2={svgWidth - padRight}
                                    y2={tick.y}
                                    stroke="currentColor"
                                    className="text-border"
                                    strokeDasharray={idx === 0 ? undefined : '4 4'}
                                    strokeWidth="1"
                                />
                                <text x={padLeft - 8} y={tick.y + 4} textAnchor="end" className="fill-muted-foreground font-mono text-[10px]">
                                    {activeMetric === 'revenue_cents'
                                        ? `$${Math.round(tick.value / 100)}`
                                        : activeMetric === 'ctr_percent'
                                          ? `${tick.value.toFixed(0)}%`
                                          : Math.round(tick.value)}
                                </text>
                            </g>
                        ))}

                        {/* Area / Line Mode */}
                        {chartStyle === 'area' && (
                            <>
                                {areaPath && <path d={areaPath} fill={`url(#${gradientId})`} />}
                                {linePath && (
                                    <path
                                        d={linePath}
                                        fill="none"
                                        stroke={metricConfig.stroke}
                                        strokeWidth="2.5"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                    />
                                )}
                            </>
                        )}

                        {/* Bar Mode */}
                        {chartStyle === 'bar' &&
                            coords.map((c, idx) => {
                                const barW = Math.max(4, Math.min(22, plotWidth / Math.max(1, coords.length) - 4));
                                const barH = Math.max(2, padTop + plotHeight - c.y);
                                return (
                                    <rect
                                        key={c.point.date}
                                        x={c.x - barW / 2}
                                        y={c.y}
                                        width={barW}
                                        height={barH}
                                        rx={3}
                                        fill={metricConfig.stroke}
                                        opacity={hoverIndex === idx ? 1 : 0.78}
                                    />
                                );
                            })}

                        {/* Hover Crosshair & Data Points */}
                        {coords.map((c, idx) => {
                            const isHovered = hoverIndex === idx;
                            const showLabel =
                                coords.length <= 10 || idx === 0 || idx === coords.length - 1 || idx % Math.ceil(coords.length / 7) === 0;

                            const sliceW = plotWidth / Math.max(1, coords.length);

                            return (
                                <g key={c.point.date}>
                                    {isHovered && (
                                        <line
                                            x1={c.x}
                                            y1={padTop}
                                            x2={c.x}
                                            y2={padTop + plotHeight}
                                            stroke={metricConfig.stroke}
                                            strokeWidth="1.2"
                                            strokeDasharray="3 3"
                                        />
                                    )}

                                    {chartStyle === 'area' && (
                                        <circle
                                            cx={c.x}
                                            cy={c.y}
                                            r={isHovered ? 5 : coords.length <= 35 ? 2.8 : 0}
                                            fill={metricConfig.stroke}
                                            className="transition-all"
                                        />
                                    )}

                                    {showLabel && (
                                        <text x={c.x} y={svgHeight - 10} textAnchor="middle" className="fill-muted-foreground font-mono text-[10px]">
                                            {c.point.label}
                                        </text>
                                    )}

                                    {/* Invisible hit column for smooth hover/touch scrubbing */}
                                    <rect
                                        x={c.x - sliceW / 2}
                                        y={padTop}
                                        width={sliceW}
                                        height={plotHeight}
                                        fill="transparent"
                                        className="cursor-pointer"
                                        onMouseEnter={() => setHoverIndex(idx)}
                                        onClick={() => setHoverIndex(idx)}
                                    />
                                </g>
                            );
                        })}

                        <title>{`${metricConfig.label} (max ${Math.round(maxVal)})`}</title>
                    </svg>
                </div>
            </CardContent>
        </Card>
    );
}
