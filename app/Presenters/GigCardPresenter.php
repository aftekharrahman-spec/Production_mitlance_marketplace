<?php

namespace App\Presenters;

use App\Enums\GigMediaType;
use App\Models\Gig;
use App\Models\GigMedia;
use App\Models\GigPackage;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Support\Collection;

class GigCardPresenter
{
    /**
     * @param  iterable<int, Gig>  $gigs
     * @return list<array<string, mixed>>
     */
    public static function collection(iterable $gigs, ?User $viewer = null): array
    {
        $items = $gigs instanceof Collection ? $gigs : collect($gigs);
        if ($items->isEmpty()) {
            return [];
        }

        $savedIds = $viewer && ! $viewer->isStaff()
            ? $viewer->savedGigs()->whereIn('gigs.id', $items->pluck('id'))->pluck('gigs.id')->flip()->all()
            : [];

        $result = [];
        foreach ($items as $gig) {
            $result[] = self::one($gig, isset($savedIds[$gig->id]));
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public static function one(Gig $gig, bool $isSaved = false): array
    {
        /** @var GigMedia|null $cover */
        $cover = $gig->media->firstWhere('type', GigMediaType::Image);

        /** @var GigPackage|null $basicPkg */
        $basicPkg = $gig->packages->where('is_active', true)->sortBy('price_cents')->first();

        /** @var SellerProfile|null $sellerProfile */
        $sellerProfile = $gig->seller->sellerProfile;

        return [
            'id' => $gig->id,
            'title' => $gig->title,
            'slug' => $gig->slug,
            'category' => $gig->category?->only(['id', 'name', 'slug']),
            'subcategory' => $gig->subcategory?->only(['id', 'name', 'slug']),
            'cover_url' => $cover ? ($cover->thumbnail_url ?? $cover->url) : null,
            'min_price_cents' => $gig->min_price_cents ?? ($basicPkg !== null ? $basicPkg->price_cents : 500),
            'delivery_days' => $basicPkg !== null ? $basicPkg->delivery_days : 3,
            'orders_count' => $gig->orders_count,
            'ranking_score' => round((float) $gig->ranking_score, 1),
            'is_featured' => (bool) $gig->is_featured,
            'is_saved' => $isSaved,
            'seller' => [
                'name' => $sellerProfile !== null ? $sellerProfile->display_name : $gig->seller->name,
                'username' => $gig->seller->username,
                'avatar' => $gig->seller->avatar,
                'country_code' => $gig->seller->country_code,
                'level' => $gig->seller->sellerLevel()->label(),
                'level_key' => $gig->seller->sellerLevel()->value,
                'rating_avg' => $sellerProfile?->rating_avg,
                'reviews_count' => $sellerProfile !== null ? $sellerProfile->reviews_count : 0,
                'is_online' => $gig->seller->isOnline(),
            ],
        ];
    }
}
