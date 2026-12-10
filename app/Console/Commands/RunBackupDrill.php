<?php

namespace App\Console\Commands;

use App\Services\BackupDrill;
use Illuminate\Console\Command;

class RunBackupDrill extends Command
{
    protected $signature = 'panel:backup-drill';

    protected $description = 'Restore the newest backup of each site into a temp folder and check what came out';

    public function handle(BackupDrill $drill): int
    {
        $result = $drill->run();

        $this->info($result['checked'].' backup(s) were checked; '.$result['failed'].' failed.');

        foreach ($result['lines'] as $line) {
            $this->warn($line);
        }

        return self::SUCCESS;
    }
}
