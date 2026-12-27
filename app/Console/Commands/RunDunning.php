<?php

namespace App\Console\Commands;

use App\Support\Dunning;
use Illuminate\Console\Command;

class RunDunning extends Command
{
    protected $signature = 'invoices:dunning';

    protected $description = 'Send overdue invoice notices on day 1, 3 and 7 and suspend when enabled';

    public function handle(): int
    {
        $result = Dunning::run();

        $this->info('Overdue notices sent: '.$result['reminded'].'. Services suspended: '.$result['suspended'].'.');

        return self::SUCCESS;
    }
}
