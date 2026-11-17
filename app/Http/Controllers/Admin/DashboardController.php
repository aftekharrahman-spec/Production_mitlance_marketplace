<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContractStatus;
use App\Enums\DisputeStatus;
use App\Enums\GigStatus;
use App\Enums\JobStatus;
use App\Enums\KycStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\TicketStatus;
use App\Enums\WithdrawalStatus;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Dispute;
use App\Models\Gig;
use App\Models\KycVerification;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProjectJob;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\EscrowLedgerService;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role as SpatieRole;

class DashboardController extends Controller
{
    public function __invoke(EscrowLedgerService $ledger): Response
    {
        $roleCounts = SpatieRole::withCount('users')->pluck('users_count', 'name');
        $ledgerSummary = $ledger->platformSummary();

        $totalGmvCents = (int) Payment::query()
            ->whereIn('status', [PaymentStatus::Succeeded->value, PaymentStatus::PartiallyRefunded->value])
            ->sum('amount_cents');

        $activeOrders = Order::query()
            ->whereIn('status', [
                OrderStatus::RequirementsPending->value,
                OrderStatus::InProgress->value,
                OrderStatus::Delivered->value,
                OrderStatus::RevisionRequested->value,
                OrderStatus::Disputed->value,
            ])
            ->count();

        $completedOrders = Order::query()->where('status', OrderStatus::Completed->value)->count();
        $activeContracts = Contract::query()->where('status', ContractStatus::Active->value)->count();
        $openJobs = ProjectJob::query()->whereIn('status', [JobStatus::Open->value, JobStatus::InReview->value])->count();

        $pendingKyc = KycVerification::query()->where('status', KycStatus::Pending->value)->count();
        $pendingGigs = Gig::query()->where('status', GigStatus::PendingReview->value)->count();
        $pendingWithdrawals = Withdrawal::query()->where('status', WithdrawalStatus::Pending->value)->count();
        $openDisputes = Dispute::query()
            ->whereIn('status', [DisputeStatus::Open->value, DisputeStatus::UnderReview->value, DisputeStatus::Escalated->value])
            ->count();
        $openTickets = SupportTicket::query()
            ->whereIn('status', [
                TicketStatus::Open->value,
                TicketStatus::InProgress->value,
                TicketStatus::WaitingOnCustomer->value,
                TicketStatus::WaitingOnAgent->value,
            ])
            ->count();

        // Cross-DB (SQLite/MySQL/Postgres) 7-day trend series computed safely
        $windowStart = CarbonImmutable::today()->subDays(6)->startOfDay();
        $recentPayments = Payment::query()
            ->whereIn('status', [PaymentStatus::Succeeded->value, PaymentStatus::PartiallyRefunded->value])
            ->where('created_at', '>=', $windowStart)
            ->get(['amount_cents', 'created_at']);

        $recentOrdersWindow = Order::query()
            ->where('created_at', '>=', $windowStart)
            ->get(['created_at']);

        $dailyTrend = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = CarbonImmutable::today()->subDays($i);
            $dayStr = $day->toDateString();

            $dayPaymentsCents = (int) $recentPayments
                ->filter(fn (Payment $p) => $p->created_at?->toDateString() === $dayStr)
                ->sum('amount_cents');

            $dayOrdersCount = $recentOrdersWindow
                ->filter(fn (Order $o) => $o->created_at?->toDateString() === $dayStr)
                ->count();

            $dailyTrend[] = [
                'date' => $day->format('M d'),
                'gmv_cents' => $dayPaymentsCents,
                'orders' => $dayOrdersCount,
            ];
        }

        return Inertia::render('admin/dashboard', [
            'stats' => [
                'totalUsers' => User::marketplaceMembers()->count(),
                'sellers' => (int) ($roleCounts[Role::Seller->value] ?? 0),
                'buyers' => (int) ($roleCounts[Role::Buyer->value] ?? 0),
                'staff' => User::where('is_staff', true)->count(),
                'newThisWeek' => User::marketplaceMembers()->where('created_at', '>=', now()->subWeek())->count(),
            ],
            'analytics' => [
                'gmv_cents' => $totalGmvCents,
                'revenue_cents' => $ledgerSummary['revenue_cents'],
                'escrow_held_cents' => $ledgerSummary['escrow_held_cents'],
                'refunded_cents' => $ledgerSummary['refunded_cents'],
                'active_orders' => $activeOrders,
                'completed_orders' => $completedOrders,
                'active_contracts' => $activeContracts,
                'open_jobs' => $openJobs,
            ],
            'queues' => [
                'pending_kyc' => $pendingKyc,
                'pending_gigs' => $pendingGigs,
                'pending_withdrawals' => $pendingWithdrawals,
                'open_disputes' => $openDisputes,
                'open_tickets' => $openTickets,
            ],
            'dailyTrend' => $dailyTrend,
            'recentUsers' => User::marketplaceMembers()
                ->latest()
                ->limit(6)
                ->get(['id', 'name', 'username', 'email', 'avatar_path', 'country_code', 'created_at']),
        ]);
    }
}
