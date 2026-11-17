<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\GigMediaType;
use App\Enums\GigStatus;
use App\Enums\JobStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Presenters\OrderPresenter;
use App\Services\EscrowLedgerService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, EscrowLedgerService $ledger): Response
    {
        /** @var User $user */
        $user = $request->user();
        $activeStatuses = array_map(fn (OrderStatus $s) => $s->value, OrderStatus::activeValues());

        if ($user->isInSellerMode()) {
            $gigCounts = $user->gigs()
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            $profile = $user->sellerProfile;
            $balances = $ledger->sellerBalances($user->id);

            $activeOrders = Order::query()
                ->where('seller_id', $user->id)
                ->whereIn('status', $activeStatuses)
                ->with([
                    'buyer:id,name,username,avatar_path',
                    'gig.media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
                ])
                ->latest('id')
                ->limit(5)
                ->get();

            return Inertia::render('dashboard/seller', [
                'stats' => [
                    'earnings' => (int) round($balances['lifetime_net_cents'] / 100),
                    'activeOrders' => Order::query()->where('seller_id', $user->id)->whereIn('status', $activeStatuses)->count(),
                    'activeGigs' => (int) ($gigCounts[GigStatus::Active->value] ?? 0),
                    'draftGigs' => (int) ($gigCounts[GigStatus::Draft->value] ?? 0),
                    'pendingGigs' => (int) ($gigCounts[GigStatus::PendingReview->value] ?? 0),
                    'maxGigs' => $user->sellerLevel()->maxActiveGigs(),
                    'sellerLevel' => $user->sellerLevel()->label(),
                    'rating' => $profile?->rating_avg,
                ],
                'recentOrders' => $activeOrders->map(fn (Order $o) => OrderPresenter::summary($o, $user))->values(),
                'onboardingComplete' => $profile?->hasCompletedOnboarding() ?? false,
                'verifications' => $user->verificationChecklist(),
            ]);
        }

        $totalSpentCents = (int) Payment::query()
            ->where('buyer_id', $user->id)
            ->where('status', PaymentStatus::Succeeded->value)
            ->sum('amount_cents');

        $buyerActiveOrders = Order::query()
            ->where('buyer_id', $user->id)
            ->whereIn('status', $activeStatuses)
            ->with([
                'seller:id,name,username,avatar_path',
                'gig.media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            ])
            ->latest('id')
            ->limit(5)
            ->get();

        return Inertia::render('dashboard/buyer', [
            'stats' => [
                'activeOrders' => Order::query()->where('buyer_id', $user->id)->whereIn('status', $activeStatuses)->count(),
                'openJobs' => $user->postedJobs()->whereIn('status', [JobStatus::Open->value, JobStatus::InReview->value])->count(),
                'unreadMessages' => $user->unreadMessagesCount(),
                'totalSpent' => (int) round($totalSpentCents / 100),
            ],
            'recentOrders' => $buyerActiveOrders->map(fn (Order $o) => OrderPresenter::summary($o, $user))->values(),
        ]);
    }
}
