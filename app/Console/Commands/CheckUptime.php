<?php

namespace App\Console\Commands;

use App\Support\UptimeChecker;
use Illuminate\Console\Command;

class CheckUptime extends Command
{
    protected $signature = 'uptime:check';

    protected $description = 'Check uptime monitors and open or resolve status page incidents';

    public function handle(UptimeChecker $checker): int
    {
        $totals = $checker->runAll();

        $this->info(
            'Checked '.$totals['checked'].' monitor(s): '
            .$totals['up'].' up, '
            .$totals['down'].' down, '
            .$totals['opened'].' incident(s) opened, '
            .$totals['resolved'].' resolved.'
        );

        return self::SUCCESS;
    }
}
