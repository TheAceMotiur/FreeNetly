<?php

namespace App\Console\Commands;

use App\Services\Staging;
use Illuminate\Console\Command;
use Throwable;

/**
 * Remove old staging copies. Runs each day. A copy can still have a mailbox
 * or another item on it; such a copy stays and the error goes to the log.
 */
class PanelStagingPrune extends Command
{
    protected $signature = 'panel:staging-prune {--days= : Days to keep staging copies}';

    protected $description = 'Remove staging copies older than the keep days';

    public function handle(Staging $staging): int
    {
        $days = $this->option('days');

        try {
            $removed = $staging->prune($days === null ? null : (int) $days);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($removed.' staging '.($removed === 1 ? 'copy' : 'copies').' removed.');

        return self::SUCCESS;
    }
}
