<?php

namespace App\Console\Commands;

use App\Services\BackupScheduler;
use Illuminate\Console\Command;

class RunBackups extends Command
{
    protected $signature = 'panel:backups';

    protected $description = 'Make the automatic website backups and prune old ones';

    public function handle(BackupScheduler $scheduler): int
    {
        $result = $scheduler->run();

        $this->info($result['made'].' backup(s) made, '.$result['pruned'].' old one(s) removed, '.$result['copied'].' copied to a remote target.');

        if ($result['skipped'] > 0) {
            $this->line($result['skipped'].' site(s) skipped: the folder is not on this host.');
        }

        return self::SUCCESS;
    }
}
