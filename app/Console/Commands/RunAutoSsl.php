<?php

namespace App\Console\Commands;

use App\Services\AutoSsl;
use Illuminate\Console\Command;

class RunAutoSsl extends Command
{
    protected $signature = 'panel:autossl';

    protected $description = 'Request missing certificates and warn before one runs out';

    public function handle(AutoSsl $autoSsl): int
    {
        $result = $autoSsl->run();

        $this->info($result['requested'].' certificate request(s) queued, '.$result['alerted'].' warning(s) sent.');

        return self::SUCCESS;
    }
}
