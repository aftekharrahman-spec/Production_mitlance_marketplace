<?php

namespace App\Services\Reputation;

use App\Enums\ContractStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\SellerLevel;
use App\Models\Contract;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\Review;
use App\Models\SellerProfile;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\EscrowLedgerService;
use App\Services\Ranking\GigRankingService;

class SellerLevelEngine
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
    ) {}

    /**
     * Recompute metrics and tier for a seller and persist to SellerProfile.
     */
    public function evaluateSeller(User $seller, bool $notifyOnUpgrade = true): ?SellerProfile
    {
        /** @var SellerProfile|null $profile */
        $profile = SellerProfile::query()->where('user_id', $seller->id)->first();
        if ($profile === null) {
            return null;
        }

        $metrics = $this->computeMetrics($seller->id);
        $targetLevel = $this->determineLevel($metrics);
        $previousOrder = $this->levelRank($profile->level);
        $nextOrder = $this->levelRank($targetLevel);

        $profile->forceFill([
            'level' => $targetLevel,
            'completed_orders_count' => $metrics['completed_orders_count'],
            'completion_rate' => $metrics['completion_rate'],
            'on_time_rate' => $metrics['on_time_rate'],
            'rating_avg' => $metrics['rating_avg'],
            'reviews_count' => $metrics['reviews_count'],
        ])->save();

        if ($notifyOnUpgrade && $nextOrder > $previousOrder) {
            $seller->notify(new MarketplaceAlert(
                category: 'orders',
                title: "Promoted to {$targetLevel->label()}!",
                body: "Congratulations! Your verified performance earned the {$targetLevel->label()} badge and higher gig limits.",
                actionUrl: route('seller.reviews.index', absolute: false),
                actionLabel: 'View Reputation',
                meta: ['level' => $targetLevel->value],
            ));
        }

        app(GigRankingService::class)->recomputeForSeller($seller->id);

        return $profile;
    }

    public function evaluateAll(bool $notifyOnUpgrade = true): int
    {
        $sellers = User::marketplaceMembers()
            ->whereHas('roles', fn ($q) => $q->where('name', Role::Seller->value))
            ->whereHas('sellerProfile')
            ->get();

        $updated = 0;

        foreach ($sellers as $seller) {
            if ($this->evaluateSeller($seller, $notifyOnUpgrade) !== null) {
                $updated++;
            }
        }

        return $updated;
    }

    /**
     * @return array{
     *     completed_orders_count: int,
     *     completion_rate: float,
     *     on_time_rate: float,
     *     rating_avg: float|null,
     *     reviews_count: int,
     *     lifetime_net_cents: int
     * }
     */
    public function computeMetrics(int $sellerId): array
    {
        $completedOrders = Order::query()
            ->where('seller_id', $sellerId)
            ->where('status', OrderStatus::Completed->value)
            ->get(['id', 'is_late', 'delivered_at', 'due_at']);

        $cancelledPaidOrders = Order::query()
            ->where('seller_id', $sellerId)
            ->where('status', OrderStatus::Cancelled->value)
            ->whereNotNull('paid_at')
            ->count();

        $completedContractsCount = Contract::query()
            ->where('seller_id', $sellerId)
            ->whereIn('status', [ContractStatus::Completed->value, ContractStatus::Ended->value])
            ->count();

        $completedCount = $completedOrders->count() + $completedContractsCount;
        $totalTerminated = $completedCount + $cancelledPaidOrders;

        $completionRate = $totalTerminated > 0
            ? round(($completedCount / $totalTerminated) * 100, 2)
            : 100.0;

        $ordersTotal = $completedOrders->count();
        if ($ordersTotal > 0) {
            $onTimeOrders = $completedOrders->filter(function (Order $o): bool {
                if ($o->is_late) {
                    return false;
                }
                if ($o->delivered_at !== null && $o->due_at !== null) {
                    return $o->delivered_at->lessThanOrEqualTo($o->due_at);
                }

                return true;
            })->count();

            $onTimeRate = round(($onTimeOrders / $ordersTotal) * 100, 2);
        } else {
            $onTimeRate = 100.0;
        }

        $reviewsCount = Review::query()
            ->where('reviewee_id', $sellerId)
            ->where('is_public', true)
            ->count();

        $ratingAvg = $reviewsCount > 0
            ? round((float) Review::query()
                ->where('reviewee_id', $sellerId)
                ->where('is_public', true)
                ->avg('overall_rating'), 2)
            : null;

        $lifetimeNetCents = $this->ledger->sellerBalances($sellerId)['lifetime_net_cents'];

        return [
            'completed_orders_count' => $completedCount,
            'completion_rate' => $completionRate,
            'on_time_rate' => $onTimeRate,
            'rating_avg' => $ratingAvg,
            'reviews_count' => $reviewsCount,
            'lifetime_net_cents' => $lifetimeNetCents,
        ];
    }

    /**
     * @param  array{completed_orders_count: int, completion_rate: float, on_time_rate: float, rating_avg: float|null, reviews_count: int, lifetime_net_cents: int}  $metrics
     */
    public function determineLevel(array $metrics): SellerLevel
    {
        $rules = PlatformSetting::sellerLevelRules();

        foreach ([
            SellerLevel::TopRated->value => SellerLevel::TopRated,
            SellerLevel::Level2->value => SellerLevel::Level2,
            SellerLevel::Level1->value => SellerLevel::Level1,
        ] as $key => $enum) {
            $req = $rules[$key];
            if (
                $metrics['completed_orders_count'] >= $req['min_orders']
                && $metrics['lifetime_net_cents'] >= $req['min_earnings_cents']
                && ($metrics['rating_avg'] ?? 0.0) >= $req['min_rating']
                && $metrics['reviews_count'] >= $req['min_reviews']
                && $metrics['completion_rate'] >= $req['min_completion_rate']
                && $metrics['on_time_rate'] >= $req['min_on_time_rate']
            ) {
                return $enum;
            }
        }

        return SellerLevel::New;
    }

    /**
     * @return array{
     *     current_level: string,
     *     current_label: string,
     *     next_level: string|null,
     *     next_label: string|null,
     *     metrics: array{completed_orders_count: int, completion_rate: float, on_time_rate: float, rating_avg: float|null, reviews_count: int, lifetime_net_cents: int},
     *     next_requirements: array{min_orders: int, min_earnings_cents: int, min_rating: float, min_reviews: int, min_completion_rate: float, min_on_time_rate: float}|null
     * }
     */
    public function progressBreakdown(User $seller): array
    {
        $current = $seller->sellerLevel();
        $metrics = $this->computeMetrics($seller->id);
        $rules = PlatformSetting::sellerLevelRules();

        $next = match ($current) {
            SellerLevel::New => SellerLevel::Level1,
            SellerLevel::Level1 => SellerLevel::Level2,
            SellerLevel::Level2 => SellerLevel::TopRated,
            SellerLevel::TopRated => null,
        };

        return [
            'current_level' => $current->value,
            'current_label' => $current->label(),
            'next_level' => $next?->value,
            'next_label' => $next?->label(),
            'metrics' => $metrics,
            'next_requirements' => $next !== null ? $rules[$next->value] : null,
        ];
    }

    private function levelRank(SellerLevel $level): int
    {
        return match ($level) {
            SellerLevel::New => 0,
            SellerLevel::Level1 => 1,
            SellerLevel::Level2 => 2,
            SellerLevel::TopRated => 3,
        };
    }
}
