<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Website;
use App\Services\AccountUsage;
use App\Services\ApacheSites;
use App\Services\Audit;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * A site that uses the whole bandwidth of its package shows a short page
 * instead of the site. The site opens again when the new month starts,
 * because the check counts the current month only.
 */
class PanelBandwidth extends Command
{
    protected $signature = 'panel:bandwidth';

    protected $description = 'Block the sites of an account that is over its bandwidth limit';

    public function handle(AccountUsage $usage, ApacheSites $sites): int
    {
        foreach (User::whereNotNull('package_id')->get() as $user) {
            $limit = (int) ($user->package?->bandwidth_mb ?? 0) * 1024 * 1024;

            if ($limit <= 0) {
                continue;
            }

            $used = $usage->bandwidthUsedBytes($user);
            $over = $used >= $limit;

            foreach (Website::where('user_id', $user->id)->get() as $website) {
                if ($over === ($website->bandwidth_blocked_at !== null)) {
                    continue;
                }

                try {
                    $sites->limitBandwidth($website->domain, $over);
                } catch (RuntimeException $exception) {
                    report($exception);
                    $this->error($website->domain.': '.$exception->getMessage());

                    continue;
                }

                $website->update(['bandwidth_blocked_at' => $over ? now() : null]);

                $text = ($over ? 'Blocked ' : 'Opened ').$website->domain.' at the bandwidth limit of '.$user->email;
                Audit::log('site.bandwidth', $text);
                $this->line($text);
            }
        }

        return self::SUCCESS;
    }
}
