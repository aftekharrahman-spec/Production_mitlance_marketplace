<?php

namespace App\Console\Commands;

use App\Services\Support\TicketSlaService;
use Illuminate\Console\Command;

class CheckSupportSla extends Command
{
    protected $signature = 'support:check-sla';

    protected $description = 'Flag active support tickets that have breached first-response or resolution SLA deadlines';

    public function handle(TicketSlaService $slaService): int
    {
        $flagged = $slaService->flagBreaches();

        $this->info("Support SLA check completed. Newly breached tickets: {$flagged}");

        return self::SUCCESS;
    }
}
