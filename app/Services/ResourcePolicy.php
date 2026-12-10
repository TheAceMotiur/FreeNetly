<?php

namespace App\Services;

use App\Models\User;
use App\Models\Website;

/**
 * Turns the limits of an account into real kernel and PHP-FPM numbers. The
 * panel records the limits today; this class gives the host worker the values
 * it needs to stop a site that uses more.
 */
class ResourcePolicy
{
    /**
     * @return array{cpu_percent: int, memory_mb: int, processes: int}
     */
    public function for(User $user): array
    {
        return [
            'cpu_percent' => (int) ($user->max_cpu_percent ?? config('panel.limits.cpu_percent', 100)),
            'memory_mb' => (int) ($user->max_memory_mb ?? config('panel.limits.memory_mb', 1024)),
            'processes' => (int) ($user->max_processes ?? config('panel.limits.processes', 40)),
        ];
    }

    /**
     * FPM children for a site. One child takes about 40 MB, and the account
     * memory is shared by all of its sites, so the cap is small.
     */
    public function maxChildren(Website $website): int
    {
        $user = $website->user;

        if (! $user instanceof User) {
            return 10;
        }

        $memory = $this->for($user)['memory_mb'];

        return max(2, min(40, (int) floor($memory / 40)));
    }

    /**
     * systemd unit lines that cap one application process.
     *
     * @return array<int, string>
     */
    public function unitLines(User $user): array
    {
        $policy = $this->for($user);

        return [
            'MemoryMax='.$policy['memory_mb'].'M',
            'CPUQuota='.$policy['cpu_percent'].'%',
            'TasksMax='.$policy['processes'],
        ];
    }
}
