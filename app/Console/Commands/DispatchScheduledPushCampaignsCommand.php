<?php

namespace App\Console\Commands;

use App\Actions\Admin\DispatchPushCampaignAction;
use App\Models\PushCampaign;
use Illuminate\Console\Command;

class DispatchScheduledPushCampaignsCommand extends Command
{
    protected $signature = 'app:dispatch-scheduled-campaigns';

    protected $description = 'Dispatch due scheduled Admin push and omnichannel campaigns.';

    public function handle(DispatchPushCampaignAction $action): int
    {
        $due = PushCampaign::query()
            ->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('id')
            ->get();

        $count = 0;
        foreach ($due as $campaign) {
            $action->handle($campaign, $campaign->creator);
            $count++;
        }

        $this->info("Dispatched {$count} due push campaign(s).");

        return self::SUCCESS;
    }
}
