<?php

namespace App\Console\Commands;

use App\Services\HostTaskService;
use Illuminate\Console\Command;

class RunHostTasks extends Command
{
    protected $signature = 'panel:host-run
        {--limit=20 : Tasks to run in this pass}
        {--server= : Run the tasks of one server only}';

    protected $description = 'Run the queued host tasks (DNS, mail, certificates, cron, apps) on a root host';

    public function handle(HostTaskService $tasks): int
    {
        $server = $this->option('server') === null || $this->option('server') === ''
            ? null
            : (int) $this->option('server');

        $result = $tasks->runPending(max(1, (int) $this->option('limit')), $server);

        $this->info($result->count().' task(s) checked.');

        foreach ($result as $task) {
            $this->line('  #'.$task->id.' '.$task->status.'  '.$task->label);
        }

        return self::SUCCESS;
    }
}
