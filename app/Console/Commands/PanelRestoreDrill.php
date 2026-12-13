<?php

namespace App\Console\Commands;

use App\Models\Backup;
use App\Models\BackupSchedule;
use App\Services\Audit;
use App\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * A real restore test. The newest full backup is opened, every dump goes into
 * a temporary database, the tables are counted, and the temporary database is
 * removed. The live sites do not change.
 */
class PanelRestoreDrill extends Command
{
    protected $signature = 'panel:restore-drill';

    protected $description = 'Restore the newest full backup into a temporary database';

    public function handle(BackupService $backups): int
    {
        $backup = Backup::where('kind', 'full')->latest()->first();

        if ($backup === null) {
            $this->record(false, 'No full backup exists yet.');
            $this->warn('No full backup exists yet.');

            return self::FAILURE;
        }

        try {
            $result = $backups->drill($backup);
        } catch (Throwable $exception) {
            $this->record(false, $exception->getMessage());
            $this->error('The restore test failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $text = 'The backup '.$backup->filename.' opened, and '.$result['databases']
            .' database(s) with '.$result['tables'].' table(s) came back in '.$result['seconds'].' s.';

        $this->record(true, $text);
        $this->info($text);

        return self::SUCCESS;
    }

    private function record(bool $ok, string $text): void
    {
        Cache::put('panel.restore_drill', [
            'at' => now()->toIso8601String(),
            'ok' => $ok,
            'text' => $text,
        ], now()->addDays(90));

        BackupSchedule::current()->update([
            'drill_at' => now(),
            'drill_ok' => $ok,
            'drill_message' => $text,
        ]);

        Audit::log($ok ? 'backup.drill' : 'backup.drill_failed', $text);
    }
}
