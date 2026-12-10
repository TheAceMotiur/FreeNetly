<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\File;

/**
 * The real limit of one account on the host: a systemd slice with a memory
 * cap, a CPU share and a process count. PHP-FPM children are capped in the
 * pool file (pm.max_children); this slice caps cron jobs, shells and app units.
 */
class SiteLimits
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly ResourcePolicy $policy,
    ) {}

    public function sliceName(User $owner): string
    {
        $name = preg_replace('/[^a-z0-9]/', '', strtolower((string) ($owner->username ?: $owner->id))) ?: 'account';

        return 'freenetly-'.$name.'.slice';
    }

    /**
     * @return array<int, string>
     */
    public function lines(User $owner): array
    {
        return [
            '[Unit]',
            'Description=FreeNetly limits for '.($owner->username ?: $owner->id),
            'Before=slices.target',
            '',
            '[Slice]',
            ...$this->policy->unitLines($owner),
            'Delegate=yes',
            '',
        ];
    }

    public function write(User $owner): string
    {
        $directory = storage_path('app/private/limits');
        File::ensureDirectoryExists($directory, 0750, true);

        $path = $directory.'/'.$this->sliceName($owner);
        file_put_contents($path, implode("\n", $this->lines($owner)));

        return $path;
    }

    /**
     * Queue one task that installs the slice and sets it on the running host.
     */
    public function apply(User $owner, ?Website $website = null): HostTask
    {
        $path = $this->write($owner);
        $slice = $this->sliceName($owner);
        $policy = $this->policy->for($owner);

        return $this->tasks->queue($owner, 'other', 'Cap CPU, memory and processes of '.($owner->username ?: $owner->id), [
            'install -m 644 '.escapeshellarg($path).' '.escapeshellarg('/etc/systemd/system/'.$slice),
            'systemctl daemon-reload',
            'systemctl set-property '.$slice.' MemoryMax='.$policy['memory_mb'].'M CPUQuota='.$policy['cpu_percent'].'% TasksMax='.$policy['processes'],
        ], $website);
    }

    /**
     * @return array{cpu_percent: int, memory_mb: int, processes: int, slice: string, path: string, exists: bool}
     */
    public function payload(User $owner): array
    {
        $policy = $this->policy->for($owner);
        $path = storage_path('app/private/limits/'.$this->sliceName($owner));

        return $policy + [
            'slice' => $this->sliceName($owner),
            'path' => $path,
            'exists' => is_file($path),
        ];
    }
}
