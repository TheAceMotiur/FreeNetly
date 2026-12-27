<?php

namespace App\Console\Commands;

use App\Support\UsageAlerts;
use Illuminate\Console\Command;

class CheckDiskUsage extends Command
{
    protected $signature = 'usage:check';

    protected $description = 'Check hosting disk usage and email customers near the limit';

    public function handle(): int
    {
        $result = UsageAlerts::run();

        $this->info('Checked '.$result['checked'].' account(s): '.$result['alerts'].' alert(s) sent, '.$result['near_limit'].' account(s) near the limit.');

        return self::SUCCESS;
    }
}
