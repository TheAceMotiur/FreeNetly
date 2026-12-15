<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Services\Audit;
use Illuminate\Console\Command;

/**
 * Remove the old rows of the activity log. The schedule runs it each day.
 */
class PanelActivityPrune extends Command
{
    protected $signature = 'panel:activity-prune {--days=90 : Days of history to keep}';

    protected $description = 'Remove activity log rows older than the chosen number of days';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $before = now()->subDays($days);

        $removed = ActivityLog::where('created_at', '<', $before)->delete();

        $this->info($removed.' old activity row(s) removed. Rows from the last '.$days.' days stay.');

        Audit::log('activity.prune', 'Removed '.$removed.' activity row(s) older than '.$days.' days');

        return self::SUCCESS;
    }
}
