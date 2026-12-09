<?php

namespace App\Console\Commands;

use App\Services\LimitWatch;
use Illuminate\Console\Command;

class EnforceLimits extends Command
{
    protected $signature = 'panel:enforce-limits {--force : Send a notice even if one was sent today}';

    protected $description = 'Mail every account that is at 80% or more of a limit';

    public function handle(LimitWatch $watch): int
    {
        $result = $watch->run((bool) $this->option('force'));

        $this->info($result['notified'].' notice(s) sent to '.$result['checked'].' account(s).');

        return self::SUCCESS;
    }
}
