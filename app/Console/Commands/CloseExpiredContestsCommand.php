<?php

namespace App\Console\Commands;

use App\Enums\ContestStatus;
use App\Models\Contest;
use App\Notifications\MarketplaceAlert;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class CloseExpiredContestsCommand extends Command
{
    protected $signature = 'contests:close-expired';

    protected $description = 'Transition expired open contests into judging (if bids exist) or closed (if empty)';

    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $judgingCount = 0;
        $closedCount = 0;

        Contest::query()
            ->where('status', ContestStatus::Open->value)
            ->where('ends_at', '<=', $now)
            ->with('buyer')
            ->orderBy('id')
            ->chunkById(50, function (Collection $contests) use ($now, &$judgingCount, &$closedCount): void {
                /** @var Contest $contest */
                foreach ($contests as $contest) {
                    if ($contest->bids_count > 0) {
                        $contest->forceFill(['status' => ContestStatus::Judging])->save();
                        $judgingCount++;

                        $contest->buyer->notify(new MarketplaceAlert(
                            category: 'orders',
                            title: "Contest bidding ended: {$contest->title}",
                            body: "Bidding has closed with {$contest->bids_count} application(s). Review Top Bid and Top Application entries to award your winner.",
                            actionUrl: route('contests.mine.show', $contest, false),
                            actionLabel: 'Review Bids & Pick Winner',
                            meta: ['contest_id' => $contest->id],
                        ));
                    } else {
                        $contest->forceFill([
                            'status' => ContestStatus::Closed,
                            'closed_at' => $now,
                        ])->save();
                        $closedCount++;
                    }
                }
            });

        $this->info("Processed expired contests: {$judgingCount} moved to judging, {$closedCount} closed without bids.");

        return self::SUCCESS;
    }
}
