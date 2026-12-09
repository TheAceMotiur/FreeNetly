<?php

namespace App\Console\Commands;

use App\Services\UsageCollector;
use Illuminate\Console\Command;

class CollectUsage extends Command
{
    protected $signature = 'panel:collect-usage';

    protected $description = 'Read the access logs and store visits, bandwidth and disk use per website';

    public function handle(UsageCollector $collector): int
    {
        $rows = $collector->collect();
        $this->info($rows.' website(s) recorded for '.now()->toDateString().'.');

        return self::SUCCESS;
    }
}
