<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('audit:prune {--days=365 : Retention window in days}')]
#[Description('Delete audit log entries older than the retention window')]
class PruneAuditLogs extends Command
{
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);
        $deleted = AuditLog::where('created_at', '<', $cutoff)->delete();

        $this->info("Pruned {$deleted} audit entries older than {$days} days (before {$cutoff->toDateString()}).");

        return self::SUCCESS;
    }
}
