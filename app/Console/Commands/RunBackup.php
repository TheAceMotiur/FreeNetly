<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class RunBackup extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Create a backup ZIP of the database and private files';

    public function handle(BackupService $backups): int
    {
        $name = $backups->create();

        if ($name === null) {
            $this->error('The backup could not be created. Check that the ZIP extension is on and storage/app is writable.');

            return self::FAILURE;
        }

        $this->info('Backup created: '.$name);

        return self::SUCCESS;
    }
}
