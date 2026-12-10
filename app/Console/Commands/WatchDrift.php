<?php

namespace App\Console\Commands;

use App\Services\DriftWatch;
use Illuminate\Console\Command;

class WatchDrift extends Command
{
    protected $signature = 'panel:drift';

    protected $description = 'Compare the DNS zones and certificates of the panel with the host';

    public function handle(DriftWatch $watch): int
    {
        $result = $watch->run();

        $this->info($result['checked'].' zone(s) were compared; '.count($result['drifted']).' finding(s).');

        foreach ($result['drifted'] as $line) {
            $this->warn($line);
        }

        return self::SUCCESS;
    }
}
