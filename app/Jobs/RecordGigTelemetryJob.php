<?php

namespace App\Jobs;

use App\Models\Gig;
use App\Services\Ranking\GigTelemetryService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Offloads high-volume gig view/click counter increments from public GET requests.
 */
class RecordGigTelemetryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public readonly int $gigId,
        public readonly bool $recordImpression = true,
        public readonly bool $recordClick = false,
        public readonly ?string $date = null,
    ) {}

    public function handle(GigTelemetryService $telemetry): void
    {
        $gig = Gig::query()->find($this->gigId, ['id']);
        if (! $gig) {
            return;
        }

        $telemetry->persistViewTelemetry(
            $gig,
            $this->recordImpression,
            $this->recordClick,
            $this->date ? CarbonImmutable::parse($this->date) : null,
        );
    }
}
