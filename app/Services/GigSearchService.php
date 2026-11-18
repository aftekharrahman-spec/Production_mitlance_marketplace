<?php

namespace App\Services;

use App\Enums\GigMediaType;
use App\Models\Gig;
use App\Models\PlatformSetting;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class GigSearchService
{
    /**
     * Search & filter active marketplace gigs.
     * Uses indexed DB queries for local/v1; structured cleanly for Scout/Meilisearch drop-in.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Gig>
     */
    public function search(array $filters, int $perPage = 12): LengthAwarePaginator
    {
        $query = Gig::query()
            ->active()
            ->whereHas('seller', fn (Builder $q) => $q->where('status', 'active')->where('is_staff', false))
            ->with([
                'seller:id,name,username,avatar_path,country_code,last_seen_at',
                'seller.sellerProfile:id,user_id,display_name,level,rating_avg,reviews_count',
                'category:id,name,slug',
                'subcategory:id,name,slug',
                'packages' => fn ($q) => $q->where('is_active', true)->select(['id', 'gig_id', 'tier', 'price_cents', 'delivery_days', 'is_active']),
                'media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            ]);

        if (! empty($filters['q'])) {
            $term = trim((string) $filters['q']);
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

            $query->where(function (Builder $q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhere('description_text', 'like', $like)
                    ->orWhereHas('tags', fn (Builder $tq) => $tq->where('tag', 'like', $like))
                    ->orWhereHas('seller', fn (Builder $sq) => $sq->where('name', 'like', $like)->orWhere('username', 'like', $like));
            });
        }

        if (! empty($filters['category'])) {
            $catSlug = (string) $filters['category'];
            $query->whereHas('category', fn (Builder $q) => $q->where('slug', $catSlug));
        }

        if (! empty($filters['subcategory'])) {
            $subSlug = (string) $filters['subcategory'];
            $query->whereHas('subcategory', fn (Builder $q) => $q->where('slug', $subSlug));
        }

        if (! empty($filters['min_price']) && is_numeric($filters['min_price'])) {
            $query->where('min_price_cents', '>=', (int) $filters['min_price'] * 100);
        }

        if (! empty($filters['max_price']) && is_numeric($filters['max_price'])) {
            $query->where('min_price_cents', '<=', (int) $filters['max_price'] * 100);
        }

        if (! empty($filters['delivery']) && is_numeric($filters['delivery'])) {
            $maxDays = (int) $filters['delivery'];
            $query->whereHas('packages', fn (Builder $pq) => $pq->where('is_active', true)->where('delivery_days', '<=', $maxDays));
        }

        if (! empty($filters['level'])) {
            $levels = is_array($filters['level']) ? $filters['level'] : explode(',', (string) $filters['level']);
            $levels = array_values(array_filter($levels));
            if ($levels !== []) {
                $query->whereHas('seller.sellerProfile', fn (Builder $pq) => $pq->whereIn('level', $levels));
            }
        }

        if (! empty($filters['country'])) {
            $country = strtoupper((string) $filters['country']);
            $query->whereHas('seller', fn (Builder $sq) => $sq->where('country_code', $country));
        }

        if (! empty($filters['online']) && filter_var($filters['online'], FILTER_VALIDATE_BOOLEAN)) {
            $query->whereHas('seller', fn (Builder $sq) => $sq->where('last_seen_at', '>=', now()->subMinutes(10)));
        }

        if (! empty($filters['options']) && is_array($filters['options'])) {
            $optionIds = array_values(array_filter(array_map('intval', $filters['options'])));
            foreach ($optionIds as $optionId) {
                $query->whereHas('metadataValues', fn (Builder $mq) => $mq->where('option_id', $optionId));
            }
        }

        $sort = (string) ($filters['sort'] ?? 'recommended');
        match ($sort) {
            'price_asc' => $query->orderBy('min_price_cents'),
            'price_desc' => $query->orderByDesc('min_price_cents'),
            'newest' => $query->latest('published_at')->latest('id'),
            'best_selling' => $query->orderByDesc('orders_count')->orderByDesc('impressions_count'),
            'trending' => $query
                ->orderByDesc('gigs.is_featured')
                ->orderByRaw('(gigs.orders_count * 3 + gigs.clicks_count + gigs.saves_count * 2 + gigs.ranking_score) DESC')
                ->latest('gigs.id'),
            'rating' => $query->leftJoin('seller_profiles as sp_sort', 'sp_sort.user_id', '=', 'gigs.user_id')
                ->orderByDesc('sp_sort.rating_avg')
                ->orderByDesc('sp_sort.reviews_count')
                ->select('gigs.*'),
            default => $this->applyRecommendedSort($query, $filters),
        };

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Fiverr-style dynamic search ranking combining precomputed 6-pillar ranking_score,
     * Mitlance's Choice featured placement, live seller online presence, and keyword relevance.
     *
     * @param  Builder<Gig>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyRecommendedSort(Builder $query, array $filters): void
    {
        $rules = PlatformSetting::gigRankingRules();
        $onlineBoost = (float) $rules['online_boost'];
        $onlineThreshold = now()->subMinutes(10)->toDateTimeString();

        $query->orderByDesc('gigs.is_featured');

        $bindings = [$onlineThreshold, $onlineBoost];
        $scoreSql = 'COALESCE(gigs.ranking_score, 50.0) + COALESCE((SELECT CASE WHEN u_rank.last_seen_at >= ? THEN ? ELSE 0 END FROM users as u_rank WHERE u_rank.id = gigs.user_id), 0)';

        if (! empty($filters['q'])) {
            $term = trim((string) $filters['q']);
            $escaped = str_replace(['%', '_'], ['\\%', '\\_'], $term);
            $scoreSql .= ' + (CASE WHEN gigs.title LIKE ? THEN 25.0 WHEN gigs.title LIKE ? THEN 14.0 ELSE 0 END)';
            $bindings[] = $escaped.'%';
            $bindings[] = '%'.$escaped.'%';
        }

        $query->orderByRaw("({$scoreSql}) DESC", $bindings)
            ->orderByDesc('gigs.orders_count')
            ->orderByDesc('gigs.id');
    }
}
