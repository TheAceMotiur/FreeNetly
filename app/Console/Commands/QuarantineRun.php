<?php

namespace App\Console\Commands;

use App\Models\MailAccount;
use App\Services\SpamQuarantine;
use Illuminate\Console\Command;

class QuarantineRun extends Command
{
    protected $signature = 'panel:quarantine {--days=30}';

    protected $description = 'Hold the new spam of every mailbox and remove old held mail';

    public function handle(SpamQuarantine $quarantine): int
    {
        $held = 0;

        MailAccount::query()
            ->where('spam_filter', true)
            ->chunkById(50, function ($accounts) use ($quarantine, &$held): void {
                foreach ($accounts as $account) {
                    $held += $quarantine->intake($account);
                }
            });

        $removed = $quarantine->purge((int) $this->option('days'));

        $this->info($held.' new message(s) held, '.$removed.' old message(s) removed.');

        return self::SUCCESS;
    }
}
