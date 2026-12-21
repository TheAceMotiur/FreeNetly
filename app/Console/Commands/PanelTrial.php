<?php

namespace App\Console\Commands;

use App\Services\BillingLicense;
use Illuminate\Console\Command;

/**
 * Start the trial clock on a new panel install. install.sh runs this once.
 * A later run keeps the saved start date, unless --restart is given.
 */
class PanelTrial extends Command
{
    protected $signature = 'panel:trial-start {--restart : Start the trial again from today}';

    protected $description = 'Start the trial clock of the panel';

    public function handle(BillingLicense $license): int
    {
        $result = $license->startTrial((bool) $this->option('restart'));

        if (! $result['enabled']) {
            $this->warn('The trial is off (PANEL_TRIAL_DAYS=0).');

            return self::SUCCESS;
        }

        if ($result['restarted']) {
            $this->info('The trial starts again. It ends on '.$result['ends_label'].'.');
        } elseif ($result['started']) {
            $this->info('The trial starts now. It ends on '.$result['ends_label'].'.');
        } else {
            $this->info('The trial is already running. It ends on '.$result['ends_label'].'.');
        }

        return self::SUCCESS;
    }
}
