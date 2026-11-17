<?php

namespace App\Http\Controllers\Public;

use App\Enums\GigMediaType;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\SellerProfile;
use App\Models\User;
use App\Presenters\GigCardPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SellerProfileController extends Controller
{
    public function show(Request $request, string $username): Response
    {
        $seller = User::marketplaceMembers()
            ->where('username', strtolower($username))
            ->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->where('name', Role::Seller->value))
            ->with('sellerProfile.skills')
            ->firstOrFail();

        /** @var SellerProfile|null $profile */
        $profile = $seller->sellerProfile;

        $activeGigs = $seller->gigs()
            ->active()
            ->with([
                'seller:id,name,username,avatar_path,country_code,last_seen_at',
                'seller.sellerProfile:id,user_id,display_name,level,rating_avg,reviews_count',
                'category:id,name,slug',
                'subcategory:id,name,slug',
                'packages' => fn ($q) => $q->where('is_active', true),
                'media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            ])
            ->orderByDesc('orders_count')
            ->latest('id')
            ->get();

        return Inertia::render('sellers/show', [
            'seller' => [
                'name' => $profile !== null ? $profile->display_name : $seller->name,
                'username' => $seller->username,
                'avatar' => $seller->avatar,
                'country_code' => $seller->country_code,
                'timezone' => $seller->timezone,
                'member_since' => $seller->created_at?->format('M Y'),
                'is_online' => $seller->isOnline(),
                'tagline' => $profile !== null ? ($profile->tagline ?? $seller->headline) : $seller->headline,
                'bio' => $profile?->bio,
                'level' => $seller->sellerLevel()->label(),
                'is_pro_verified' => $profile !== null && $profile->is_pro_verified,
                'response_time_minutes' => $profile?->response_time_minutes,
                'completion_rate' => $profile !== null ? $profile->completion_rate : 100.0,
                'on_time_rate' => $profile !== null ? $profile->on_time_rate : 100.0,
                'rating_avg' => $profile?->rating_avg,
                'reviews_count' => $profile !== null ? $profile->reviews_count : 0,
                'completed_orders_count' => $profile !== null ? $profile->completed_orders_count : 0,
                'languages' => $profile !== null ? $profile->languages : [],
                'education' => $profile !== null ? $profile->education : [],
                'certifications' => $profile !== null ? $profile->certifications : [],
                'portfolio_urls' => $profile !== null ? $profile->portfolio_urls : [],
                'skills' => $profile !== null ? $profile->skills->pluck('name')->values()->all() : [],
            ],
            'gigs' => GigCardPresenter::collection($activeGigs, $request->user()),
        ]);
    }
}
