<?php

namespace App\Console\Commands;

use App\Services\LifecycleWatch;
use Illuminate\Console\Command;

class RunLifecycle extends Command
{
    protected $signature = 'panel:lifecycle';

    protected $description = 'End expired trials and send win-back notes';

    public function handle(LifecycleWatch $watch): int
    {
        $result = $watch->run();

        $this->info($result['trials'].' trial(s) ended, '.$result['winback'].' win-back note(s) sent.');

        return self::SUCCESS;
    }
}
