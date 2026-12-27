<?php

namespace App\Console\Commands;

use App\Support\RenewalReminders;
use Illuminate\Console\Command;

class SendRenewalReminders extends Command
{
    protected $signature = 'renewals:remind';

    protected $description = 'Email customers whose domains or hosting renew in the next 14 days';

    public function handle(): int
    {
        $result = RenewalReminders::send();

        $this->info('Sent '.$result['customers'].' renewal reminder email(s) for '.$result['items'].' service(s).');

        return self::SUCCESS;
    }
}
