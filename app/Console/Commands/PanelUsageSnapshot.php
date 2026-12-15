<?php

namespace App\Console\Commands;

use App\Models\UsageSnapshot;
use App\Models\User;
use App\Services\AccountUsage;
use Illuminate\Console\Command;

/**
 * Stores one usage row per account per day. The account page shows the
 * last 30 rows, so the owner can see how disk and bandwidth grow.
 */
class PanelUsageSnapshot extends Command
{
    protected $signature = 'panel:usage-snapshot';

    protected $description = 'Store the daily disk and bandwidth use of every account';

    public function handle(AccountUsage $usage): int
    {
        $day = now()->toDateString();
        $count = 0;

        foreach (User::whereNotNull('package_id')->whereNull('suspended_at')->get() as $user) {
            $diskMb = (int) round($usage->diskUsedBytes($user, true) / (1024 * 1024), 2);
            $bandwidthMb = (int) round($usage->bandwidthUsedBytes($user, true) / (1024 * 1024), 2);

            UsageSnapshot::updateOrCreate(
                ['user_id' => $user->id, 'day' => $day],
                [
                    'disk_mb' => max(0, $diskMb),
                    'bandwidth_mb' => max(0, $bandwidthMb),
                ],
            );

            $count++;
        }

        $this->line('Stored usage for '.$count.' account(s).');

        return self::SUCCESS;
    }
}
