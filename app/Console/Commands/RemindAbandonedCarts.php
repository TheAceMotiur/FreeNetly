<?php

namespace App\Console\Commands;

use App\Support\AbandonedCarts;
use Illuminate\Console\Command;

class RemindAbandonedCarts extends Command
{
    protected $signature = 'carts:remind';

    protected $description = 'Email people who saved their cart but did not finish the order';

    public function handle(): int
    {
        $result = AbandonedCarts::remind();

        $this->info('Abandoned cart emails sent: '.$result['sent'].'.');

        return self::SUCCESS;
    }
}
