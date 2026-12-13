<?php

namespace App\Services;

use App\Models\User;
use RuntimeException;

/**
 * Disk quota for the site users. Each site has its own Linux user, so the
 * package disk limit becomes a user quota on the folder of that user.
 */
class DiskQuota
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @return array{fstype: string, tools: bool, mounted: bool, active: bool}
     */
    public function status(): array
    {
        $default = ['fstype' => 'unknown', 'tools' => false, 'mounted' => false, 'active' => false];

        $data = json_decode($this->helper->run('quota:status'), true);

        return is_array($data) ? array_merge($default, $data) : $default;
    }

    public function enable(): string
    {
        return $this->helper->runLong('quota:enable');
    }

    public function apply(string $domain, int $megabytes): void
    {
        $this->helper->run('quota:apply', $domain, (string) $megabytes);
    }

    /**
     * @throws RuntimeException
     */
    public function applyForAccount(User $user): int
    {
        $limit = (int) ($user->package?->disk_mb ?? 0);
        $sites = $user->websites;

        if ($limit <= 0 || $sites->isEmpty()) {
            return 0;
        }

        // The package limit covers the whole account, so the sites share it.
        // The hard limits then add up to the package limit.
        $share = max(64, intdiv($limit, $sites->count()));
        $count = 0;

        foreach ($sites as $website) {
            $this->apply($website->domain, $share);
            $count++;
        }

        return $count;
    }
}
