<?php

namespace App\Console\Commands;

use App\Support\Activity;
use App\Support\StaffAlerts;
use Illuminate\Console\Command;

class SendStaffDigest extends Command
{
    protected $signature = 'staff:digest';

    protected $description = 'Email staff a digest of new tickets, paid orders, stuck payments and open requests';

    public function handle(): int
    {
        if (! StaffAlerts::enabled()) {
            $this->info('Staff digest is turned off in Settings.');

            return self::SUCCESS;
        }

        $result = StaffAlerts::send();
        $data = $result['data'];

        $this->info('Staff digest sent to '.$result['sent'].' recipient(s): '
            .count($data['tickets']).' ticket(s), '
            .count($data['orders']).' paid order(s), '
            .count($data['stuck']).' stuck payment(s), '
            .count($data['refunds']).' request(s).');

        Activity::log('staff.digest', 'Daily staff digest sent to '.$result['sent'].' recipient(s).', [
            'tickets' => count($data['tickets']),
            'orders' => count($data['orders']),
            'stuck' => count($data['stuck']),
            'refunds' => count($data['refunds']),
        ]);

        return self::SUCCESS;
    }
}
