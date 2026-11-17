<?php

namespace App\Http\Controllers\Marketplace;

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

        // Module stats are wired in as each phase lands (orders, earnings, messages...).
        return $user->isInSellerMode()
            ? Inertia::render('dashboard/seller', [
                'stats' => [
                    'earnings' => 0,
                    'activeOrders' => 0,
                    'activeGigs' => 0,
                    'rating' => null,
                ],
            ])
            : Inertia::render('dashboard/buyer', [
                'stats' => [
                    'activeOrders' => 0,
                    'openJobs' => 0,
                    'unreadMessages' => 0,
                    'totalSpent' => 0,
                ],
            ]);
    }
}
