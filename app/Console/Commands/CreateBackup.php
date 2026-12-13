<?php

namespace App\Console\Commands;

use App\Services\Audit;
use App\Services\BackupService;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;
use Throwable;

class CreateBackup extends Command
{
    protected $signature = 'panel:backup';

    protected $description = 'Create a full backup of websites and databases';

    public function handle(BackupService $backups): int
    {
        try {
            $backup = $backups->createFull();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        Audit::log('backup.create', 'Scheduled full backup '.$backup->filename);
        $this->info('Backup created: '.$backup->filename);

        if ($this->offsite($backup->path())) {
            $backup->update(['offsite_at' => now()]);
        }

        $removed = $backups->prune();

        if ($removed > 0) {
            $this->info('Removed '.$removed.' old backup(s).');
        }

        return self::SUCCESS;
    }

    /**
     * Copy the new backup to another place. PANEL_OFFSITE_CMD gets the file
     * path in {file}, for example:
     * rclone copy {file} remote:freenetly/backups
     */
    private function offsite(string $path): bool
    {
        $command = trim((string) config('panel.offsite_command'));

        if ($command === '') {
            return false;
        }

        $line = str_replace('{file}', escapeshellarg($path), $command);
        $process = Process::fromShellCommandline($line, base_path(), null, null, 900);
        $process->run();

        if (! $process->isSuccessful()) {
            $this->warn('The off-site copy failed: '.trim($process->getErrorOutput()));
            Audit::log('backup.offsite_failed', 'The off-site copy failed for '.basename($path));

            return false;
        }

        $this->info('The off-site copy is done.');
        Audit::log('backup.offsite', 'Copied '.basename($path).' off-site');

        return true;
    }
}
