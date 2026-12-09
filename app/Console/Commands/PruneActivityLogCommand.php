<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\LoginEvent;
use Illuminate\Console\Command;

class PruneActivityLogCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'activity:prune {--days= : Keep entries newer than this many days}';

    /**
     * @var string
     */
    protected $description = 'Delete audit trail and sign-in entries older than the retention window';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('panel.activity.retention_days', 180));

        if ($days < 1) {
            $this->error('Keep at least one day of history.');

            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);
        $entries = ActivityLog::query()->where('created_at', '<', $cutoff)->delete();
        $logins = LoginEvent::query()->where('created_at', '<', $cutoff)->delete();

        $this->info('Removed '.$entries.' log entries and '.$logins.' sign-in records older than '.$days.' days.');

        return self::SUCCESS;
    }
}
