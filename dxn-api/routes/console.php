<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Retention for analytics_events; the window is configurable from admin settings.
Schedule::command('analytics:prune')
    ->daily()
    ->withoutOverlapping();
