<?php

namespace App\Jobs;

use App\Actions\Admin\DispatchPushCampaignAction;
use App\Models\PushCampaign;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendPushCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly int $campaignId,
        public readonly ?int $actorId = null,
    ) {}

    public function handle(DispatchPushCampaignAction $action): void
    {
        $campaign = PushCampaign::query()->find($this->campaignId);
        if (! $campaign) {
            return;
        }

        $actor = $this->actorId ? User::query()->find($this->actorId) : null;
        $action->handle($campaign, $actor);
    }
}
