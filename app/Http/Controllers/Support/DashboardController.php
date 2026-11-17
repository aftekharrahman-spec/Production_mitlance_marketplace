<?php

namespace App\Http\Controllers\Support;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        // Ticket/dispute metrics are wired in Phase 8 (Support Desk).
        return Inertia::render('support/dashboard', [
            'stats' => [
                'openTickets' => 0,
                'awaitingReply' => 0,
                'openDisputes' => 0,
                'slaBreaches' => 0,
            ],
        ]);
    }
}
