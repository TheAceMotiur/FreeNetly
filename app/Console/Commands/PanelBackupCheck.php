<?php

namespace App\Console\Commands;

use App\Models\Backup;
use App\Services\Audit;
use App\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Check that the newest full backup can be read and extracted. This proves the
 * backup is good without touching the live sites.
 */
class PanelBackupCheck extends Command
{
    protected $signature = 'panel:backup-check';

    protected $description = 'Verify the newest full backup';

    public function handle(BackupService $backups): int
    {
        $backup = Backup::where('kind', 'full')->latest()->first();

        if ($backup === null) {
            $this->warn('No full backup exists yet.');
            Cache::put('panel.backup_check', ['at' => now()->toIso8601String(), 'ok' => false, 'text' => 'No full backup exists.'], now()->addDay());

            return self::SUCCESS;
        }

        if (! is_file($backup->path())) {
            $this->error('The backup file is gone: '.$backup->filename);
            Cache::put('panel.backup_check', ['at' => now()->toIso8601String(), 'ok' => false, 'text' => 'The file '.$backup->filename.' is missing.'], now()->addDay());

            return self::FAILURE;
        }

        try {
            $result = $backups->verify($backup);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            Cache::put('panel.backup_check', ['at' => now()->toIso8601String(), 'ok' => false, 'text' => $exception->getMessage()], now()->addDay());
            Audit::log('backup.check_failed', 'The check of '.$backup->filename.' failed');

            return self::FAILURE;
        }

        Cache::put('panel.backup_check', ['at' => now()->toIso8601String(), 'ok' => true, 'text' => 'The backup is good.'], now()->addDay());
        Audit::log('backup.check', 'Checked backup '.$backup->filename);
        $this->info('The backup is good: '.$result['files'].' files, '.$result['databases'].' database(s), '.$result['tables'].' table(s).');

        return self::SUCCESS;
    }
}
