<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\GigStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isInSellerMode()) {
            $gigCounts = $user->gigs()
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            $profile = $user->sellerProfile;

            return Inertia::render('dashboard/seller', [
                'stats' => [
                    'earnings' => 0,
                    'activeOrders' => 0,
                    'activeGigs' => (int) ($gigCounts[GigStatus::Active->value] ?? 0),
                    'draftGigs' => (int) ($gigCounts[GigStatus::Draft->value] ?? 0),
                    'pendingGigs' => (int) ($gigCounts[GigStatus::PendingReview->value] ?? 0),
                    'maxGigs' => $user->sellerLevel()->maxActiveGigs(),
                    'sellerLevel' => $user->sellerLevel()->label(),
                    'rating' => $profile?->rating_avg,
                ],
                'onboardingComplete' => $profile?->hasCompletedOnboarding() ?? false,
                'verifications' => $user->verificationChecklist(),
            ]);
        }

        return Inertia::render('dashboard/buyer', [
            'stats' => [
                'activeOrders' => 0,
                'openJobs' => 0,
                'unreadMessages' => 0,
                'totalSpent' => 0,
            ],
        ]);
    }
}
