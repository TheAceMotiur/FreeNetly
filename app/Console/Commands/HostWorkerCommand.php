<?php

namespace App\Console\Commands;

use App\Services\HostWorker;
use Illuminate\Console\Command;

class HostWorkerCommand extends Command
{
    protected $signature = 'panel:host-worker
        {--remove : Remove the worker files}
        {--status : Show the worker state}';

    protected $description = 'Install the root worker that runs the panel schedule every minute';

    public function handle(HostWorker $worker): int
    {
        if ($this->option('status')) {
            $status = $worker->status();
            $this->line($status['message']);

            foreach ($status['lines'] as $line) {
                $this->line('  '.$line);
            }

            return self::SUCCESS;
        }

        $result = $this->option('remove') ? $worker->remove() : $worker->install();

        $result['ok'] ? $this->info($result['message']) : $this->error($result['message']);

        foreach ($result['lines'] as $line) {
            $this->line('  '.$line);
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
