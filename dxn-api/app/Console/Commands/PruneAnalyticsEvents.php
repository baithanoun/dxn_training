<?php

namespace App\Console\Commands;

use App\Models\AnalyticsEvent;
use App\Models\Setting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('analytics:prune {--days= : Override the retention window in days}')]
#[Description('Delete analytics events older than the configured retention window')]
class PruneAnalyticsEvents extends Command
{
    public function handle(): int
    {
        $days = (int) ($this->option('days')
            ?? Setting::get('analytics_retention_days', Setting::DEFAULTS['analytics_retention_days']));
        $days = max(1, $days);

        $cutoff = now()->subDays($days);
        $deleted = AnalyticsEvent::where('created_at', '<', $cutoff)->delete();

        // Replies kept for resent answers; a phone that was offline this long starts over anyway.
        DB::table('completion_attempts')->where('created_at', '<', now()->subDays(90))->delete();

        $this->info("Pruned {$deleted} analytics events older than {$days} days (before {$cutoff->toDateString()}).");

        return self::SUCCESS;
    }
}
