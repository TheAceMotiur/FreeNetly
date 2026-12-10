<?php

namespace App\Console\Commands;

use App\Services\MailWatch;
use Illuminate\Console\Command;

class WatchMail extends Command
{
    protected $signature = 'panel:mail-watch';

    protected $description = 'Read the mail queue and stop a mailbox that is over its daily send limit';

    public function handle(MailWatch $watch): int
    {
        $result = $watch->run();

        $this->info($result['lines'] === []
            ? 'The mail queue holds '.$result['depth'].' message(s) and no mailbox is over its limit.'
            : implode(' ', $result['lines']));

        return self::SUCCESS;
    }
}
