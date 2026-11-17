<?php

namespace App\Http\Controllers\Support;

use App\Enums\DisputeStatus;
use App\Http\Controllers\Controller;
use App\Models\Dispute;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $openDisputes = Dispute::query()
            ->whereIn('status', [
                DisputeStatus::Open->value,
                DisputeStatus::UnderReview->value,
                DisputeStatus::Escalated->value,
            ])
            ->count();

        return Inertia::render('support/dashboard', [
            'stats' => [
                'openTickets' => 0,
                'awaitingReply' => 0,
                'openDisputes' => $openDisputes,
                'slaBreaches' => 0,
            ],
        ]);
    }
}
