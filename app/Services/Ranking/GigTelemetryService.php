<?php

namespace App\Services\Ranking;

use App\Enums\OrderStatus;
use App\Jobs\RecordGigTelemetryJob;
use App\Models\Gig;
use App\Models\GigDailyStat;
use App\Models\GigPackage;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class GigTelemetryService
{
    public function recordViewTelemetry(Gig $gig, bool $recordImpression = true, bool $recordClick = false, ?CarbonInterface $date = null): void
    {
        if (! $recordImpression && ! $recordClick) {
            return;
        }

        if ((bool) config('mitlance.telemetry.async', false) && config('queue.default') !== 'sync') {
            $queue = (string) config('mitlance.telemetry.queue', 'default');
            RecordGigTelemetryJob::dispatch(
                $gig->id,
                $recordImpression,
                $recordClick,
                $date?->toDateString(),
            )->onQueue($queue);

            return;
        }

        $this->persistViewTelemetry($gig, $recordImpression, $recordClick, $date);
    }

    public function persistViewTelemetry(Gig $gig, bool $recordImpression = true, bool $recordClick = false, ?CarbonInterface $date = null): void
    {
        if ($recordImpression) {
            Gig::query()->whereKey($gig->id)->increment('impressions_count');
            $this->recordImpression($gig, 1, $date);
        }

        if ($recordClick) {
            Gig::query()->whereKey($gig->id)->increment('clicks_count');
            $this->recordClick($gig, 1, $date);
        }
    }

    public function recordImpression(Gig $gig, int $count = 1, ?CarbonInterface $date = null): void
    {
        if ($count <= 0) {
            return;
        }

        $this->ensureDailyStatRow($gig->id, $date);
        GigDailyStat::query()
            ->where('gig_id', $gig->id)
            ->where('stat_date', $this->resolveDateString($date))
            ->increment('impressions_count', $count);
    }

    public function recordClick(Gig $gig, int $count = 1, ?CarbonInterface $date = null): void
    {
        if ($count <= 0) {
            return;
        }

        $this->ensureDailyStatRow($gig->id, $date);
        GigDailyStat::query()
            ->where('gig_id', $gig->id)
            ->where('stat_date', $this->resolveDateString($date))
            ->increment('clicks_count', $count);
    }

    public function recordSaveChange(Gig $gig, bool $saved, ?CarbonInterface $date = null): void
    {
        $stat = $this->findOrCreateDailyStat($gig->id, $date);

        if ($saved) {
            $stat->increment('saves_count');
        } elseif ($stat->saves_count > 0) {
            $stat->decrement('saves_count');
        }
    }

    public function recordOrderPlaced(Gig $gig, int $sellerNetCents, ?CarbonInterface $date = null): void
    {
        $dateStr = $this->resolveDateString($date);
        $this->ensureDailyStatRow($gig->id, $date);

        $query = GigDailyStat::query()
            ->where('gig_id', $gig->id)
            ->where('stat_date', $dateStr);

        $query->increment('orders_count');
        if ($sellerNetCents > 0) {
            $query->increment('revenue_cents', $sellerNetCents);
        }
    }

    public function recordOrderCancelled(Gig $gig, ?CarbonInterface $date = null): void
    {
        $this->ensureDailyStatRow($gig->id, $date);
        GigDailyStat::query()
            ->where('gig_id', $gig->id)
            ->where('stat_date', $this->resolveDateString($date))
            ->increment('cancelled_orders_count');
    }

    /**
     * Deterministically backfill 30 days of daily telemetry for gigs that already have
     * lifetime funnel totals (e.g. seeded or legacy gigs) so charts render immediately.
     */
    public function ensureHistoricalBackfill(Gig $gig): void
    {
        $totalImpressions = max(0, (int) $gig->impressions_count);
        $totalClicks = max(0, (int) $gig->clicks_count);
        $totalOrders = max(0, (int) $gig->orders_count);
        $totalSaves = max(0, (int) $gig->saves_count);

        if ($totalImpressions === 0 && $totalClicks === 0 && $totalOrders === 0) {
            return;
        }

        if (GigDailyStat::query()->where('gig_id', $gig->id)->exists()) {
            return;
        }

        $days = 30;
        $today = CarbonImmutable::today();
        $baseNetOrderCents = (int) round(max(500, (int) ($gig->min_price_cents ?? 5000)) * 0.8);

        $weights = [];
        $weightSum = 0.0;
        for ($i = 0; $i < $days; $i++) {
            // Upward momentum toward recent days + deterministic wave per gig ID
            $dayIndex = $days - 1 - $i; // 0 = 29 days ago, 29 = today
            $trend = 0.55 + (($dayIndex / ($days - 1)) * 0.90);
            $wave = 1.0 + (0.28 * sin(($dayIndex + ($gig->id * 3)) * 0.65));
            $w = max(0.15, $trend * $wave);
            $weights[$i] = $w;
            $weightSum += $w;
        }

        $imprAllocated = 0;
        $clicksAllocated = 0;
        $ordersAllocated = 0;
        $savesAllocated = 0;

        $rows = [];
        $nowTs = now();

        for ($i = 0; $i < $days; $i++) {
            $dateStr = $today->subDays($days - 1 - $i)->toDateString();
            $ratio = $weights[$i] / max(0.0001, $weightSum);

            $impr = $i === $days - 1
                ? max(0, $totalImpressions - $imprAllocated)
                : (int) round($totalImpressions * $ratio);
            $imprAllocated += $impr;

            $clk = $i === $days - 1
                ? max(0, $totalClicks - $clicksAllocated)
                : (int) round($totalClicks * $ratio);
            $clicksAllocated += $clk;

            $ord = $i === $days - 1
                ? max(0, $totalOrders - $ordersAllocated)
                : (int) round($totalOrders * $ratio);
            $ordersAllocated += $ord;

            $sav = $i === $days - 1
                ? max(0, $totalSaves - $savesAllocated)
                : (int) round($totalSaves * $ratio);
            $savesAllocated += $sav;

            $rows[] = [
                'gig_id' => $gig->id,
                'stat_date' => $dateStr,
                'impressions_count' => max(0, $impr),
                'clicks_count' => max(0, $clk),
                'orders_count' => max(0, $ord),
                'cancelled_orders_count' => 0,
                'saves_count' => max(0, $sav),
                'revenue_cents' => max(0, $ord) * $baseNetOrderCents,
                'created_at' => $nowTs,
                'updated_at' => $nowTs,
            ];
        }

        GigDailyStat::query()->insertOrIgnore($rows);
    }

    /**
     * Build a complete daily time-series with period-over-period growth deltas.
     *
     * @param  iterable<int>  $gigIds
     * @return array{
     *     range_days: int,
     *     points: list<array{
     *         date: string,
     *         label: string,
     *         impressions: int,
     *         clicks: int,
     *         orders: int,
     *         saves: int,
     *         revenue_cents: int,
     *         ctr_percent: float,
     *         cvr_percent: float
     *     }>,
     *     totals: array{
     *         impressions: int,
     *         clicks: int,
     *         orders: int,
     *         saves: int,
     *         revenue_cents: int,
     *         ctr_percent: float,
     *         cvr_percent: float
     *     },
     *     deltas: array{
     *         impressions_pct: float,
     *         clicks_pct: float,
     *         orders_pct: float,
     *         revenue_pct: float
     *     }
     * }
     */
    public function buildTimeSeries(iterable $gigIds, int $days = 30): array
    {
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;
        $ids = collect($gigIds)->map(fn ($id) => (int) $id)->filter()->values()->all();

        $today = CarbonImmutable::today();
        $currentStart = $today->subDays($days - 1);
        $previousStart = $currentStart->subDays($days);
        $previousEnd = $currentStart->subDay();

        $currentByDate = [];
        $prevImpressions = 0;
        $prevClicks = 0;
        $prevOrders = 0;
        $prevRevenue = 0;

        if ($ids !== []) {
            $stats = GigDailyStat::query()
                ->whereIn('gig_id', $ids)
                ->where('stat_date', '>=', $previousStart->toDateString())
                ->selectRaw('stat_date, SUM(impressions_count) as impr, SUM(clicks_count) as clk, SUM(orders_count) as ord, SUM(saves_count) as sav, SUM(revenue_cents) as rev')
                ->groupBy('stat_date')
                ->get();

            foreach ($stats as $row) {
                $dStr = CarbonImmutable::parse((string) $row->stat_date)->toDateString();
                if ($dStr >= $currentStart->toDateString()) {
                    $currentByDate[$dStr] = [
                        'impressions' => (int) ($row->impr ?? 0),
                        'clicks' => (int) ($row->clk ?? 0),
                        'orders' => (int) ($row->ord ?? 0),
                        'saves' => (int) ($row->sav ?? 0),
                        'revenue_cents' => (int) ($row->rev ?? 0),
                    ];
                } elseif ($dStr <= $previousEnd->toDateString()) {
                    $prevImpressions += (int) ($row->impr ?? 0);
                    $prevClicks += (int) ($row->clk ?? 0);
                    $prevOrders += (int) ($row->ord ?? 0);
                    $prevRevenue += (int) ($row->rev ?? 0);
                }
            }
        }

        $points = [];
        $totImpressions = 0;
        $totClicks = 0;
        $totOrders = 0;
        $totSaves = 0;
        $totRevenue = 0;

        for ($i = 0; $i < $days; $i++) {
            $dateObj = $currentStart->addDays($i);
            $dStr = $dateObj->toDateString();
            $dayData = $currentByDate[$dStr] ?? [
                'impressions' => 0,
                'clicks' => 0,
                'orders' => 0,
                'saves' => 0,
                'revenue_cents' => 0,
            ];

            $impr = $dayData['impressions'];
            $clk = $dayData['clicks'];
            $ord = $dayData['orders'];
            $sav = $dayData['saves'];
            $rev = $dayData['revenue_cents'];

            $totImpressions += $impr;
            $totClicks += $clk;
            $totOrders += $ord;
            $totSaves += $sav;
            $totRevenue += $rev;

            $points[] = [
                'date' => $dStr,
                'label' => $dateObj->format('M j'),
                'impressions' => $impr,
                'clicks' => $clk,
                'orders' => $ord,
                'saves' => $sav,
                'revenue_cents' => $rev,
                'ctr_percent' => $impr > 0 ? round(($clk / $impr) * 100, 2) : 0.0,
                'cvr_percent' => $clk > 0 ? round(($ord / $clk) * 100, 2) : 0.0,
            ];
        }

        return [
            'range_days' => $days,
            'points' => $points,
            'totals' => [
                'impressions' => $totImpressions,
                'clicks' => $totClicks,
                'orders' => $totOrders,
                'saves' => $totSaves,
                'revenue_cents' => $totRevenue,
                'ctr_percent' => $totImpressions > 0 ? round(($totClicks / $totImpressions) * 100, 2) : 0.0,
                'cvr_percent' => $totClicks > 0 ? round(($totOrders / $totClicks) * 100, 2) : 0.0,
            ],
            'deltas' => [
                'impressions_pct' => $this->computeDeltaPercent($totImpressions, $prevImpressions),
                'clicks_pct' => $this->computeDeltaPercent($totClicks, $prevClicks),
                'orders_pct' => $this->computeDeltaPercent($totOrders, $prevOrders),
                'revenue_pct' => $this->computeDeltaPercent($totRevenue, $prevRevenue),
            ],
        ];
    }

    /**
     * Build a compact 14-day sparkline array for a single Gig.
     *
     * @return list<array{date: string, label: string, impressions: int, clicks: int, orders: int}>
     */
    public function buildSparkline(Gig $gig, int $days = 14): array
    {
        $this->ensureHistoricalBackfill($gig);

        $today = CarbonImmutable::today();
        $start = $today->subDays($days - 1);

        $rows = GigDailyStat::query()
            ->where('gig_id', $gig->id)
            ->where('stat_date', '>=', $start->toDateString())
            ->get()
            ->keyBy(fn (GigDailyStat $s) => CarbonImmutable::parse((string) $s->stat_date)->toDateString());

        $result = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $start->addDays($i);
            $dStr = $d->toDateString();
            /** @var GigDailyStat|null $row */
            $row = $rows->get($dStr);

            $result[] = [
                'date' => $dStr,
                'label' => $d->format('M j'),
                'impressions' => $row !== null ? $row->impressions_count : 0,
                'clicks' => $row !== null ? $row->clicks_count : 0,
                'orders' => $row !== null ? $row->orders_count : 0,
            ];
        }

        return $result;
    }

    /**
     * Compare a Gig's marketplace performance against active peers in its Category.
     *
     * @return array{
     *     category_name: string,
     *     peer_gigs_count: int,
     *     gig_ctr_percent: float,
     *     category_ctr_percent: float,
     *     gig_cvr_percent: float,
     *     category_cvr_percent: float,
     *     gig_ranking_score: float,
     *     category_ranking_score: float,
     *     gig_min_price_cents: int,
     *     category_min_price_cents: int,
     *     percentile_rank: int
     * }
     */
    public function buildCategoryBenchmarks(Gig $gig): array
    {
        $peersQuery = Gig::query()->active();
        if ($gig->category_id !== null) {
            $peersQuery->where('category_id', $gig->category_id);
        }

        /** @var Collection<int, Gig> $peers */
        $peers = $peersQuery->get(['id', 'impressions_count', 'clicks_count', 'orders_count', 'ranking_score', 'min_price_cents']);
        $peerCount = max(1, $peers->count());

        $peerImpr = (int) $peers->sum('impressions_count');
        $peerClicks = (int) $peers->sum('clicks_count');
        $peerOrders = (int) $peers->sum('orders_count');

        $catCtr = $peerImpr > 0 ? round(($peerClicks / $peerImpr) * 100, 2) : 4.5;
        $catCvr = $peerClicks > 0 ? round(($peerOrders / $peerClicks) * 100, 2) : 8.0;
        $catRank = round((float) ($peers->avg('ranking_score') ?? 55.0), 1);
        $catPrice = (int) round((float) ($peers->avg('min_price_cents') ?? 5000));

        $gigImpr = max(0, (int) $gig->impressions_count);
        $gigClicks = max(0, (int) $gig->clicks_count);
        $gigOrders = max(0, (int) $gig->orders_count);

        $gigCtr = $gigImpr > 0 ? round(($gigClicks / $gigImpr) * 100, 2) : 0.0;
        $gigCvr = $gigClicks > 0 ? round(($gigOrders / $gigClicks) * 100, 2) : 0.0;
        $gigRank = round((float) $gig->ranking_score, 1);

        $beatenPeers = $peers->filter(fn (Gig $p) => (float) $p->ranking_score <= $gigRank)->count();
        $percentile = (int) max(1, min(99, round(($beatenPeers / $peerCount) * 100)));

        return [
            'category_name' => $gig->category !== null ? $gig->category->name : 'Marketplace',
            'peer_gigs_count' => $peerCount,
            'gig_ctr_percent' => $gigCtr,
            'category_ctr_percent' => $catCtr,
            'gig_cvr_percent' => $gigCvr,
            'category_cvr_percent' => $catCvr,
            'gig_ranking_score' => $gigRank,
            'category_ranking_score' => $catRank,
            'gig_min_price_cents' => (int) ($gig->min_price_cents ?? 5000),
            'category_min_price_cents' => $catPrice,
            'percentile_rank' => $percentile,
        ];
    }

    /**
     * Build per-package-tier order and revenue mix for a Gig.
     *
     * @return list<array{
     *     tier: string,
     *     label: string,
     *     name: string,
     *     price_cents: int,
     *     delivery_days: int,
     *     orders_count: int,
     *     revenue_cents: int,
     *     share_percent: float
     * }>
     */
    public function buildPackageBreakdown(Gig $gig): array
    {
        $gig->loadMissing('packages');

        $orderStats = Order::query()
            ->where('gig_id', $gig->id)
            ->whereNotIn('status', [OrderStatus::PendingPayment->value, OrderStatus::Cancelled->value])
            ->selectRaw('package_tier, COUNT(*) as cnt, COALESCE(SUM(seller_net_cents), 0) as rev')
            ->groupBy('package_tier')
            ->get()
            ->keyBy('package_tier');

        $activePackages = $gig->packages
            ->where('is_active', true)
            ->sortBy(fn (GigPackage $p) => $p->tier->order())
            ->values();

        $realOrdersSum = (int) $orderStats->sum('cnt');
        $fallbackTotalOrders = max(0, (int) $gig->orders_count);

        $items = [];
        $totalOrdersForShare = $realOrdersSum > 0 ? $realOrdersSum : max(1, $fallbackTotalOrders);

        foreach ($activePackages as $idx => $pkg) {
            $tierVal = $pkg->tier->value;
            $statRow = $orderStats->get($tierVal);

            if ($realOrdersSum > 0) {
                $cnt = (int) ($statRow->cnt ?? 0);
                $rev = (int) ($statRow->rev ?? 0);
            } else {
                // Proportional split for seeded historical orders when Order rows don't exist for all seeded counts
                $weights = $activePackages->count() === 3 ? [0.45, 0.38, 0.17] : [1.0];
                $w = $weights[$idx] ?? 0.25;
                $cnt = (int) round($fallbackTotalOrders * $w);
                $rev = $cnt * (int) round($pkg->price_cents * 0.8);
            }

            $items[] = [
                'tier' => $tierVal,
                'label' => $pkg->tier->label(),
                'name' => $pkg->name,
                'price_cents' => $pkg->price_cents,
                'delivery_days' => $pkg->delivery_days,
                'orders_count' => $cnt,
                'revenue_cents' => $rev,
                'share_percent' => ($realOrdersSum > 0 || $fallbackTotalOrders > 0)
                    ? round(($cnt / $totalOrdersForShare) * 100, 1)
                    : 0.0,
            ];
        }

        return $items;
    }

    private function resolveDateString(?CarbonInterface $date = null): string
    {
        return ($date ? CarbonImmutable::instance($date) : CarbonImmutable::today())->toDateString();
    }

    private function ensureDailyStatRow(int $gigId, ?CarbonInterface $date = null): void
    {
        $dateStr = $this->resolveDateString($date);
        $now = CarbonImmutable::now();

        GigDailyStat::query()->insertOrIgnore([
            'gig_id' => $gigId,
            'stat_date' => $dateStr,
            'impressions_count' => 0,
            'clicks_count' => 0,
            'orders_count' => 0,
            'cancelled_orders_count' => 0,
            'saves_count' => 0,
            'revenue_cents' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function findOrCreateDailyStat(int $gigId, ?CarbonInterface $date = null): GigDailyStat
    {
        $dateStr = $this->resolveDateString($date);
        $this->ensureDailyStatRow($gigId, $date);

        /** @var GigDailyStat $stat */
        $stat = GigDailyStat::query()
            ->where('gig_id', $gigId)
            ->where('stat_date', $dateStr)
            ->firstOrFail();

        return $stat;
    }

    private function computeDeltaPercent(int $current, int $previous): float
    {
        if ($previous <= 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
