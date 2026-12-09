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

// The audit trail is kept for a year; older entries are no longer actionable.
Schedule::command('audit:prune')
    ->daily()
    ->withoutOverlapping();
