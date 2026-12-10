<?php

namespace App\Console\Commands;

use App\Models\CronJob;
use App\Models\User;
use App\Services\CronJobService;
use Illuminate\Console\Command;

/**
 * Each crontab line writes its exit code and output to the home folder of the
 * account. This command reads those files and stores one run per line, so the
 * history of a job comes from the real runs and not only from the panel.
 */
class CollectCronRuns extends Command
{
    protected $signature = 'panel:cron-collect {--limit=500 : Most runs to store for one account}';

    protected $description = 'Store the cron runs the host wrote, with their exit codes and output';

    public function handle(CronJobService $cron): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $owners = User::query()
            ->whereIn('id', CronJob::query()->select('user_id'))
            ->orderBy('id')
            ->get();
        $recorded = 0;
        $skipped = 0;

        foreach ($owners as $owner) {
            $result = $cron->collect($owner, $limit);

            $recorded += $result['recorded'];
            $skipped += $result['skipped'];
        }

        $this->info($recorded.' run(s) stored for '.$owners->count().' account(s).'
            .($skipped > 0 ? ' '.$skipped.' line(s) skipped.' : ''));

        return self::SUCCESS;
    }
}
