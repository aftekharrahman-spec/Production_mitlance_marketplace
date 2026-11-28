<?php

namespace App\Presenters;

use App\Models\Contest;
use App\Models\ContestBid;
use App\Models\Skill;
use App\Services\Contests\ContestScoringService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ContestPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function card(Contest $contest): array
    {
        return [
            'id' => $contest->id,
            'contest_number' => $contest->contest_number,
            'title' => $contest->title,
            'slug' => $contest->slug,
            'excerpt' => Str::limit(strip_tags($contest->description), 175),
            'prize_cents' => $contest->prize_cents,
            'currency' => $contest->currency,
            'min_bidcoins' => $contest->min_bidcoins,
            'is_guaranteed' => $contest->is_guaranteed,
            'is_featured' => $contest->is_featured,
            'status' => $contest->status->value,
            'status_label' => $contest->status->label(),
            'bids_count' => $contest->bids_count,
            'total_bidcoins_staked' => $contest->total_bidcoins_staked,
            'highest_bidcoins' => $contest->highest_bidcoins,
            'is_accepting_bids' => $contest->isAcceptingBidsNow(),
            'category' => [
                'id' => $contest->category->id,
                'name' => $contest->category->name,
                'slug' => $contest->category->slug,
            ],
            'subcategory' => $contest->relationLoaded('subcategory') && $contest->subcategory ? [
                'id' => $contest->subcategory->id,
                'name' => $contest->subcategory->name,
                'slug' => $contest->subcategory->slug,
            ] : null,
            'skills' => $contest->relationLoaded('skills')
                ? $contest->skills->map(fn (Skill $s) => ['id' => $s->id, 'name' => $s->name, 'slug' => $s->slug])->values()->all()
                : [],
            'buyer' => [
                'id' => $contest->buyer->id,
                'name' => $contest->buyer->name,
                'username' => $contest->buyer->username,
                'country_code' => $contest->buyer->country_code,
            ],
            'winner' => $contest->relationLoaded('winnerUser') && $contest->winnerUser ? [
                'id' => $contest->winnerUser->id,
                'name' => $contest->winnerUser->name,
                'username' => $contest->winnerUser->username,
            ] : null,
            'ends_at' => $contest->ends_at->toIso8601String(),
            'awarded_at' => $contest->awarded_at?->toIso8601String(),
            'created_at' => $contest->created_at?->toIso8601String(),
        ];
    }

    /**
     * Build ranked contest bids with Top Bid & Top Application indicators.
     *
     * @param  Collection<int, ContestBid>  $bids
     * @return array{
     *     items: list<array<string, mixed>>,
     *     top_bid: array<string, mixed>|null,
     *     top_application: array<string, mixed>|null
     * }
     */
    public static function rankedBids(
        Contest $contest,
        Collection $bids,
        ContestScoringService $scoring,
        bool $includePrivateNotes = false,
        string $sort = 'top_bid',
    ): array {
        $ranks = $scoring->rankMaps($bids);
        $maxStake = max(1, (int) $bids->max('bidcoins_spent'));

        $mapped = $bids->map(function (ContestBid $bid) use ($ranks, $maxStake, $includePrivateNotes): array {
            $seller = $bid->seller;
            $profile = $seller->sellerProfile;

            return [
                'id' => $bid->id,
                'contest_id' => $bid->contest_id,
                'bidcoins_spent' => $bid->bidcoins_spent,
                'boost_count' => $bid->boost_count,
                'bid_share_percent' => (int) round(($bid->bidcoins_spent / $maxStake) * 100),
                'proposed_price_cents' => $bid->proposed_price_cents,
                'delivery_days' => $bid->delivery_days,
                'pitch' => $bid->pitch,
                'deliverable_highlights' => $bid->deliverable_highlights,
                'portfolio_url' => $bid->portfolio_url,
                'application_score' => round((float) $bid->application_score, 1),
                'buyer_rating' => $bid->buyer_rating,
                'buyer_note' => $includePrivateNotes ? $bid->buyer_note : null,
                'status' => $bid->status->value,
                'status_label' => $bid->status->label(),
                'bid_rank' => $ranks['bid_ranks'][$bid->id] ?? null,
                'application_rank' => $ranks['app_ranks'][$bid->id] ?? null,
                'is_top_bid' => $ranks['top_bid_id'] === $bid->id,
                'is_top_application' => $ranks['top_application_id'] === $bid->id,
                'awarded_at' => $bid->awarded_at?->toIso8601String(),
                'created_at' => $bid->created_at?->toIso8601String(),
                'seller' => [
                    'id' => $seller->id,
                    'name' => $profile?->display_name ?: $seller->name,
                    'username' => $seller->username,
                    'avatar' => $seller->avatar,
                    'country_code' => $seller->country_code,
                    'is_online' => $seller->isOnline(),
                    'level' => $seller->sellerLevel()->label(),
                    'is_pro_verified' => $profile !== null && (bool) $profile->is_pro_verified,
                    'rating_avg' => $profile?->rating_avg !== null ? round((float) $profile->rating_avg, 2) : null,
                    'reviews_count' => $profile !== null ? $profile->reviews_count : 0,
                    'completed_orders_count' => $profile !== null ? $profile->completed_orders_count : 0,
                ],
            ];
        });

        $sorted = match ($sort) {
            'top_application' => $mapped->sort(fn (array $a, array $b): int => ($b['application_score'] <=> $a['application_score']) ?: ($b['bidcoins_spent'] <=> $a['bidcoins_spent']))->values(),
            'rating' => $mapped->sort(fn (array $a, array $b): int => (($b['buyer_rating'] ?? 0) <=> ($a['buyer_rating'] ?? 0)) ?: ($b['application_score'] <=> $a['application_score']))->values(),
            'fastest' => $mapped->sort(fn (array $a, array $b): int => ($a['delivery_days'] <=> $b['delivery_days']) ?: ($b['bidcoins_spent'] <=> $a['bidcoins_spent']))->values(),
            'newest' => $mapped->sortByDesc('id')->values(),
            default => $mapped->sort(fn (array $a, array $b): int => ($b['bidcoins_spent'] <=> $a['bidcoins_spent']) ?: ($b['application_score'] <=> $a['application_score']))->values(),
        };

        /** @var list<array<string, mixed>> $items */
        $items = $sorted->all();
        $topBid = collect($items)->firstWhere('is_top_bid', true);
        $topApp = collect($items)->firstWhere('is_top_application', true);

        return [
            'items' => $items,
            'top_bid' => is_array($topBid) ? $topBid : null,
            'top_application' => is_array($topApp) ? $topApp : null,
        ];
    }
}
