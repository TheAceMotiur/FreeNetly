<?php

namespace App\Console\Commands;

use App\Services\DeliverabilityWatch;
use Illuminate\Console\Command;

class CheckDeliverability extends Command
{
    protected $signature = 'panel:deliverability';

    protected $description = 'Score the mail DNS of every site and keep the result';

    public function handle(DeliverabilityWatch $watch): int
    {
        $result = $watch->sweep();

        $this->line($result['checked'].' site(s) checked, '.$result['low'].' under 75.');

        return self::SUCCESS;
    }
}
