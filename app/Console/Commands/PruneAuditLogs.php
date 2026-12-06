<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PruneAuditLogs extends Command
{
    protected $signature = 'audit:prune
        {--days= : Retention in days; defaults to the audit_log_retention_days option}
        {--dry-run : Only report how many rows would be deleted}';

    protected $description = 'Delete audit log records older than the retention period';

    public function handle()
    {
        if (!Schema::hasTable('audit_logs')) {
            $this->warn('Table audit_logs does not exist; nothing to prune.');

            return 0;
        }

        $days = (int) ($this->option('days') ?: option('audit_log_retention_days', 180));

        if ($days < 1) {
            $this->error('Retention must be at least 1 day.');

            return 1;
        }

        if ($days < 180) {
            $this->warn('Retention below 180 days is shorter than the six-month minimum required by level-2 classified protection.');
        }

        $before = now()->subDays($days);
        $query = AuditLog::where('created_at', '<', $before);

        if ($this->option('dry-run')) {
            $this->info("Would delete {$query->count()} record(s) older than {$before}.");

            return 0;
        }

        $deleted = $query->delete();
        $this->info("Deleted {$deleted} record(s) older than {$before}.");

        return 0;
    }
}
