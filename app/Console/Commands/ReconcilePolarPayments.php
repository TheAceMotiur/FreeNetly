<?php

namespace App\Console\Commands;

use App\Services\PolarReconcile;
use Illuminate\Console\Command;

class ReconcilePolarPayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Check Polar for paid invoices that missed the webhook and alert on pending orders';

    public function handle(PolarReconcile $reconcile): int
    {
        $result = $reconcile->unpaidInvoices();

        $this->info('Checked '.$result['checked'].' unpaid invoice(s): '.$result['paid'].' marked paid, '.$result['errors'].' error(s).');

        $reconcile->paidWithPending(true);

        return self::SUCCESS;
    }
}
