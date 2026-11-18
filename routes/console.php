<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('orders:auto-complete')->hourly();
Schedule::command('wallet:settle-clearance')->hourly();
Schedule::command('sellers:recompute-levels')->daily();
Schedule::command('support:check-sla')->everyFifteenMinutes();
Schedule::command('app:dispatch-scheduled-campaigns')->everyMinute();
Schedule::command('gigs:recompute-ranking')->everyThirtyMinutes();
Schedule::command('gigs:recompute-ranking')->everyThirtyMinutes();
