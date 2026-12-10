<?php

namespace App\Console\Commands;

use App\Services\UsageDigest;
use Illuminate\Console\Command;

class SendUsageDigest extends Command
{
    protected $signature = 'panel:usage-digest';

    protected $description = 'Send each account one monthly note with its disk, traffic, sites and open invoices';

    public function handle(UsageDigest $digest): int
    {
        $sent = $digest->sendAll();

        $this->info($sent.' note(s) put on the queue.');

        return self::SUCCESS;
    }
}
