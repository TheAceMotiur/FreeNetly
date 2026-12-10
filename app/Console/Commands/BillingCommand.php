<?php

namespace App\Console\Commands;

use App\Services\Billing;
use Illuminate\Console\Command;

class BillingCommand extends Command
{
    protected $signature = 'panel:billing';

    protected $description = 'Mark unpaid invoices overdue and send a reminder';

    public function handle(Billing $billing): int
    {
        $invoices = $billing->overdue();
        $this->line(count($invoices).' invoice(s) marked overdue.');

        return self::SUCCESS;
    }
}
