<?php

namespace App\Console\Commands;

use App\Services\Reputation\SellerLevelEngine;
use Illuminate\Console\Command;

class RecomputeSellerLevels extends Command
{
    protected $signature = 'sellers:recompute-levels';

    protected $description = 'Nightly evaluation of seller reputation metrics and Seller Level tier upgrades.';

    public function handle(SellerLevelEngine $engine): int
    {
        $evaluated = $engine->evaluateAll();
        $this->info("Evaluated reputation and levels for {$evaluated} seller profile(s).");

        return self::SUCCESS;
    }
}
