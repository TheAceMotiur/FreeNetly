<?php

namespace App\Console\Commands;

use App\Models\BackupSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Runs the full backup when the plan on the Backups page says it is due.
 * The Laravel scheduler calls this every five minutes.
 */
class PanelBackupSchedule extends Command
{
    protected $signature = 'panel:backup-schedule';

    protected $description = 'Run the scheduled full backup and the restore test';

    public function handle(): int
    {
        $schedule = BackupSchedule::current();

        if (! $schedule->isDue()) {
            return self::SUCCESS;
        }

        $lock = Cache::lock('panel.backup.schedule', 1800);

        if (! $lock->get()) {
            $this->info('Another backup run is active.');

            return self::SUCCESS;
        }

        try {
            $code = $this->call('panel:backup');

            $schedule->update([
                'last_run_at' => now(),
                'last_status' => $code === self::SUCCESS ? 'ok' : 'failed',
                'last_message' => $code === self::SUCCESS
                    ? 'The backup is ready.'
                    : 'The backup failed. Read the panel log.',
            ]);

            if ($code !== self::SUCCESS) {
                return $code;
            }
        } finally {
            $lock->release();
        }

        if ($schedule->fresh()?->drillDue()) {
            $this->call('panel:restore-drill');
        }

        return self::SUCCESS;
    }
}
