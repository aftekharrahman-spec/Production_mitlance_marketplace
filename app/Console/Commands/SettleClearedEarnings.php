<?php

namespace App\Console\Commands;

use App\Actions\Wallet\SettleClearedEarningsAction;
use Illuminate\Console\Command;

class SettleClearedEarnings extends Command
{
    protected $signature = 'wallet:settle-clearance';

    protected $description = 'Settle matured pending-clearance escrow releases into available seller wallet balances.';

    public function handle(SettleClearedEarningsAction $action): int
    {
        $count = $action->settleAllMatured();
        $this->info("Settled {$count} matured clearance ledger release(s).");

        return self::SUCCESS;
    }
}
