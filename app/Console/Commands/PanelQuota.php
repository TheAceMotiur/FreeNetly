<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit;
use App\Services\DiskQuota;
use Illuminate\Console\Command;
use Throwable;

/**
 * Put the package disk limit on every site as a user quota. Runs each hour.
 */
class PanelQuota extends Command
{
    protected $signature = 'panel:quota';

    protected $description = 'Apply the package disk limit to every site';

    public function handle(DiskQuota $quota): int
    {
        try {
            $status = $quota->status();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if (! $status['active']) {
            $this->warn('Disk quota is off. Turn it on in the admin panel (Accounts page).');

            return self::SUCCESS;
        }

        $applied = 0;
        $failed = 0;

        foreach (User::whereNotNull('package_id')->with('package', 'websites')->get() as $user) {
            try {
                $applied += $quota->applyForAccount($user);
            } catch (Throwable $exception) {
                $failed++;
                $this->warn($user->email.': '.$exception->getMessage());
            }
        }

        $this->info($applied.' site(s) got the disk limit, '.$failed.' failed.');

        if ($applied > 0) {
            Audit::log('quota.apply', 'Applied the disk limit to '.$applied.' site(s)');
        }

        return self::SUCCESS;
    }
}
