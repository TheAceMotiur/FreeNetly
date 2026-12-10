<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\MailOps;
use App\Services\Monitor;
use Illuminate\Console\Command;

class MonitorCommand extends Command
{
    protected $signature = 'panel:monitor {--mail : Also check mailbox sizes}';

    protected $description = 'Sample site resource use, make alerts and check mailbox sizes';

    public function handle(Monitor $monitor, MailOps $mail): int
    {
        $result = $monitor->capture();
        $this->line($result['sites'].' site sample(s) written.');

        if ($this->option('mail')) {
            $checked = 0;
            $warned = 0;

            User::query()->chunkById(50, function ($users) use ($mail, &$checked, &$warned): void {
                foreach ($users as $user) {
                    $row = $mail->refresh($user);
                    $checked += $row['checked'];
                    $warned += $row['warned'];
                }
            });

            $this->line($checked.' mailbox(es) checked, '.$warned.' warning(s) sent.');
        }

        return self::SUCCESS;
    }
}
