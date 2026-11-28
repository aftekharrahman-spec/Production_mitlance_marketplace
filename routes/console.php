<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('orders:auto-complete')
    ->hourly()
    ->withoutOverlapping(45)
    ->onOneServer()
    ->runInBackground();

Schedule::command('wallet:settle-clearance')
    ->hourly()
    ->withoutOverlapping(45)
    ->onOneServer()
    ->runInBackground();

Schedule::command('sellers:recompute-levels')
    ->daily()
    ->withoutOverlapping(120)
    ->onOneServer()
    ->runInBackground();

Schedule::command('support:check-sla')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer()
    ->runInBackground();

Schedule::command('app:dispatch-scheduled-campaigns')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer()
    ->runInBackground();

Schedule::command('gigs:recompute-ranking')
    ->everyThirtyMinutes()
    ->withoutOverlapping(25)
    ->onOneServer()
    ->runInBackground();

Schedule::command('contests:close-expired')
    ->hourly()
    ->withoutOverlapping(30)
    ->onOneServer()
    ->runInBackground();
