<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


// Requires a real scheduler runner (cron/systemd/worker) on the host.
// Defining the schedule alone does not execute it.
\Illuminate\Support\Facades\Schedule::command('hrm:prune-attendance-evidence')
    ->dailyAt('03:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();
