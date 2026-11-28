<?php

namespace App\Services\Contests;

use App\Enums\ContestBidStatus;
use App\Enums\SellerLevel;
use App\Models\Contest;
use App\Models\ContestBid;
use Illuminate\Support\Collection;

/**
 * Computes transparent Top Bid (#1 highest Bidcoin stake) and Top Application
 * (composite 0–100 quality + Bidcoin competitiveness + seller reputation + buyer rating)
 * metrics for every Contest leaderboard.
 */
class ContestScoringService
{
    public function recomputeContest(Contest $contest): void
    {
        /** @var Collection<int, ContestBid> $activeBids */
        $activeBids = $contest->bids()
            ->whereIn('status', [
                ContestBidStatus::Submitted->value,
                ContestBidStatus::Shortlisted->value,
                ContestBidStatus::Winner->value,
            ])
            ->with('seller.sellerProfile')
            ->get();

        $bidsCount = $activeBids->count();
        $totalStaked = (int) $activeBids->sum('bidcoins_spent');
        $highestBidcoins = $bidsCount > 0 ? (int) $activeBids->max('bidcoins_spent') : 0;
        $referenceMax = max($highestBidcoins, max(1, $contest->min_bidcoins));

        foreach ($activeBids as $bid) {
            $score = $this->scoreBid($bid, $referenceMax);
            if (abs((float) $bid->application_score - $score) > 0.005) {
                $bid->forceFill(['application_score' => $score])->saveQuietly();
            }
        }

        $contest->forceFill([
            'bids_count' => $bidsCount,
            'total_bidcoins_staked' => $totalStaked,
            'highest_bidcoins' => $highestBidcoins,
        ])->save();
    }

    public function scoreBid(ContestBid $bid, int $referenceMaxBidcoins): float
    {
        $bid->loadMissing('seller.sellerProfile');
        $profile = $bid->seller->sellerProfile;

        // 1. Bidcoin Competitiveness (0–35 pts)
        $bidRatio = min(1.0, max(0.0, $bid->bidcoins_spent / max(1, $referenceMaxBidcoins)));
        $bidScore = $bidRatio * 35.0;

        // 2. Seller Reputation & Trust (0–30 pts)
        $ratingAvg = $profile?->rating_avg !== null ? (float) $profile->rating_avg : 4.6;
        $ratingPoints = min(20.0, max(0.0, ($ratingAvg / 5.0) * 20.0));

        $levelPoints = match ($profile?->level) {
            SellerLevel::TopRated => 10.0,
            SellerLevel::Level2 => 7.5,
            SellerLevel::Level1 => 5.0,
            default => 2.5,
        };
        $reputationScore = $ratingPoints + $levelPoints;

        // 3. Application Completeness (0–20 pts)
        $pitchLen = mb_strlen(trim($bid->pitch));
        $pitchPoints = min(10.0, ($pitchLen / 280.0) * 10.0);
        $deliverablesPoints = ($bid->deliverable_highlights && mb_strlen(trim($bid->deliverable_highlights)) >= 20) ? 5.0 : 0.0;
        $portfolioPoints = ! empty($bid->portfolio_url) ? 5.0 : 0.0;
        $completenessScore = $pitchPoints + $deliverablesPoints + $portfolioPoints;

        // 4. Buyer Review Signal (0–15 pts)
        if ($bid->buyer_rating !== null && $bid->buyer_rating >= 1 && $bid->buyer_rating <= 5) {
            $buyerSignal = ($bid->buyer_rating / 5.0) * 13.0;
        } else {
            $buyerSignal = 6.5;
        }
        if ($bid->status === ContestBidStatus::Shortlisted || $bid->status === ContestBidStatus::Winner) {
            $buyerSignal += 2.0;
        }

        return round(min(100.0, $bidScore + $reputationScore + $completenessScore + $buyerSignal), 2);
    }

    /**
     * Resolve deterministic Top Bid ID (#1 highest Bidcoin stake) and Top Application ID.
     *
     * @param  Collection<int, ContestBid>  $bids
     * @return array{top_bid_id: int|null, top_application_id: int|null, bid_ranks: array<int, int>, app_ranks: array<int, int>}
     */
    public function rankMaps(Collection $bids): array
    {
        $active = $bids->filter(fn (ContestBid $b): bool => $b->status->isActiveEntry())->values();
        if ($active->isEmpty()) {
            return [
                'top_bid_id' => null,
                'top_application_id' => null,
                'bid_ranks' => [],
                'app_ranks' => [],
            ];
        }

        $byBid = $active->sort(function (ContestBid $a, ContestBid $b): int {
            return ($b->bidcoins_spent <=> $a->bidcoins_spent)
                ?: ($b->application_score <=> $a->application_score)
                ?: ($a->id <=> $b->id);
        })->values();

        $byApp = $active->sort(function (ContestBid $a, ContestBid $b): int {
            return ($b->application_score <=> $a->application_score)
                ?: ($b->bidcoins_spent <=> $a->bidcoins_spent)
                ?: ($a->id <=> $b->id);
        })->values();

        $bidRanks = [];
        foreach ($byBid as $index => $bid) {
            $bidRanks[$bid->id] = $index + 1;
        }

        $appRanks = [];
        foreach ($byApp as $index => $bid) {
            $appRanks[$bid->id] = $index + 1;
        }

        return [
            'top_bid_id' => $byBid->first()?->id,
            'top_application_id' => $byApp->first()?->id,
            'bid_ranks' => $bidRanks,
            'app_ranks' => $appRanks,
        ];
    }
}
