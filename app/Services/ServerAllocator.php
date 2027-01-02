<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\ServerGroup;
use Illuminate\Support\Collection;

/**
 * Picks the server for a new hosting account and enforces the quotas.
 *
 * Rules:
 * - A plan with a server group uses only the active servers in that group.
 * - A plan without a group can use any active server with free quota.
 * - A server or group with max_accounts (or 0 / empty) has no limit.
 * - The server with the most free room gets the next account, so all
 *   servers in a group are used.
 */
class ServerAllocator
{
    /**
     * @return Collection<int, Server>
     */
    public function activeServers(): Collection
    {
        return Server::query()
            ->where('is_active', true)
            ->with('group')
            ->orderBy('priority')
            ->orderBy('id')
            ->get();
    }

    public function used(Server $server): int
    {
        return HostingAccount::where('server_id', $server->id)->where('status', 'active')->count();
    }

    public function groupUsed(ServerGroup $group): int
    {
        $ids = $group->servers()->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        return HostingAccount::whereIn('server_id', $ids)->where('status', 'active')->count();
    }

    public function serverFull(Server $server): bool
    {
        if (! $server->hasQuota()) {
            return false;
        }

        return $this->used($server) >= $server->max_accounts;
    }

    public function groupFull(?ServerGroup $group): bool
    {
        if ($group === null || ! $group->hasQuota()) {
            return false;
        }

        return $this->groupUsed($group) >= $group->max_accounts;
    }

    /**
     * Pick a server for a new account. Returns null when no server rows exist
     * at all: then the single panel from Integrations is used.
     *
     * @throws IntegrationException when no server has free quota
     */
    public function choose(?HostingPlan $plan = null): ?Server
    {
        if (! Server::query()->exists()) {
            return null;
        }

        $servers = $this->activeServers();

        if ($servers->isEmpty()) {
            throw new IntegrationException('No hosting server is active. Turn on a server in Admin → Servers, or add one.');
        }

        $group = null;

        if ($plan?->server_group_id) {
            $group = ServerGroup::find($plan->server_group_id);

            if (! $group) {
                throw new IntegrationException('The server group of plan "'.$plan->name.'" no longer exists. Pick a server group on the plan.');
            }

            if (! $group->is_active) {
                throw new IntegrationException('The server group "'.$group->name.'" is off. Turn it on in Admin → Servers, or pick another group on the plan.');
            }

            if ($this->groupFull($group)) {
                throw new IntegrationException('The server group "'.$group->name.'" reached its quota of '.$group->max_accounts.' active accounts. Raise the quota or add a server to the group.');
            }
        }

        if ($group) {
            $candidates = $servers->where('server_group_id', $group->id)->values();
        } else {
            $candidates = $servers->values();
        }

        if ($candidates->isEmpty()) {
            throw new IntegrationException('The server group "'.($group?->name ?? '').'" has no active server. Add a server to the group.');
        }

        $open = $candidates->filter(function (Server $server) {
            if ($this->serverFull($server)) {
                return false;
            }

            $serverGroup = $server->group;

            return $serverGroup === null || ($serverGroup->is_active && ! $this->groupFull($serverGroup));
        })->values();

        if ($open->isEmpty()) {
            if ($group) {
                throw new IntegrationException('All servers in the group "'.$group->name.'" are at their account quota. Raise a quota or add a server to the group.');
            }

            throw new IntegrationException('All servers are at their account quota. Raise a quota or add a server in Admin → Servers.');
        }

        // Load = used / quota. A server without a quota is measured against the
        // busiest server, so accounts spread over all of them.
        $maxUsed = max(1, (int) $open->max(fn (Server $server) => $this->used($server)));

        $scored = $open->map(function (Server $server) use ($maxUsed) {
            $used = $this->used($server);
            $load = $server->hasQuota() ? $used / $server->max_accounts : $used / ($maxUsed + 1);

            return ['server' => $server, 'load' => $load, 'used' => $used];
        })->sort(function (array $a, array $b) {
            return [$a['load'], $a['used'], $a['server']->priority, $a['server']->id]
                <=> [$b['load'], $b['used'], $b['server']->priority, $b['server']->id];
        })->values();

        return $scored->first()['server'];
    }
}
