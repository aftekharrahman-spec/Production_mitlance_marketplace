<?php

namespace App\Console\Commands;

use App\Services\Ranking\GigRankingService;
use Illuminate\Console\Command;

class RecomputeGigRankingsCommand extends Command
{
    protected $signature = 'gigs:recompute-ranking {--seller= : Optional seller user ID to recompute}';

    protected $description = 'Recompute Fiverr-style 6-pillar ranking scores and breakdowns for marketplace gigs';

    public function handle(GigRankingService $rankingService): int
    {
        $sellerOption = $this->option('seller');

        if (is_numeric($sellerOption)) {
            $count = $rankingService->recomputeForSeller((int) $sellerOption);
            $this->info("Recomputed ranking scores for {$count} gig(s) owned by seller #{$sellerOption}.");

            return self::SUCCESS;
        }

        $count = $rankingService->recomputeAll();
        $this->info("Recomputed ranking scores for {$count} gig(s) across Mitlance.");

        return self::SUCCESS;
    }
}
