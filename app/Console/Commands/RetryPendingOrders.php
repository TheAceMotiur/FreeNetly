<?php

namespace App\Console\Commands;

use App\Services\PolarReconcile;
use Illuminate\Console\Command;

class RetryPendingOrders extends Command
{
    protected $signature = 'payments:retry-pending';

    protected $description = 'Try again to activate orders on paid invoices that are still pending';

    public function handle(PolarReconcile $reconcile): int
    {
        $result = $reconcile->retryAllPending();

        $this->info('Retried '.$result['retried'].' invoice(s): '.$result['activated'].' order(s) activated.');

        foreach ($result['notes'] as $note) {
            $this->line(' - '.$note);
        }

        return self::SUCCESS;
    }
}
