<?php

namespace App\Console\Commands;

use App\Services\Uptime;
use Illuminate\Console\Command;

class CheckUptime extends Command
{
    protected $signature = 'panel:uptime';

    protected $description = 'Open every site and store the answer time, then warn the owner of a site that is down';

    public function handle(Uptime $uptime): int
    {
        $result = $uptime->checkAll();

        $this->info($result['sites'].' site(s) checked, '.$result['down'].' did not answer.');

        return self::SUCCESS;
    }
}
