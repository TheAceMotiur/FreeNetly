<?php

namespace App\Console\Commands;

use App\Models\ApiRequestLog;
use App\Models\UsageSnapshot;
use Illuminate\Console\Command;

class PrunePanelData extends Command
{
    protected $signature = 'panel:prune {--days=30 : Days of API log to keep}';

    protected $description = 'Remove old API request logs and usage snapshots';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $logs = ApiRequestLog::query()->where('created_at', '<', now()->subDays($days))->delete();
        $snapshots = UsageSnapshot::query()
            ->where('captured_on', '<', now()->subDays((int) config('panel.usage.history_days', 90))->toDateString())
            ->delete();

        $this->info($logs.' API log row(s) and '.$snapshots.' usage row(s) removed.');

        return self::SUCCESS;
    }
}
