<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a server row into a machine the panel can use: install the worker,
 * set its roles and read a small capacity report.
 */
class Provisioner
{
    private const ROLES = ['web', 'database', 'mail', 'dns', 'backup'];

    public function __construct(private readonly HostTaskService $tasks) {}

    public function installWorker(Server $server, User $actor): HostTask
    {
        return $this->tasks->queue(
            $actor,
            'provision',
            'Install worker on '.$server->hostname,
            [
                'cd '.escapeshellarg(base_path()),
                'php artisan panel:host-worker',
                'php artisan panel:host-worker --status',
            ],
            null,
            $server,
        );
    }

    /**
     * @param  array<int, string>  $roles
     */
    public function setRoles(Server $server, array $roles): Server
    {
        $roles = array_values(array_unique(array_intersect($roles, self::ROLES)));

        if ($roles === []) {
            throw ValidationException::withMessages(['roles' => 'Choose at least one role.']);
        }

        $server->update(['roles' => $roles]);

        return $server;
    }

    public function ping(Server $server): Server
    {
        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());

        $server->update([
            'last_seen_at' => now(),
            'capacity' => [
                'accounts' => $server->used(),
                'max_accounts' => $server->max_accounts,
                'disk_free_mb' => $free !== false ? (int) round($free / 1024 / 1024) : null,
                'disk_total_mb' => $total !== false ? (int) round($total / 1024 / 1024) : null,
            ],
        ]);

        return $server;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function overview(): array
    {
        return Server::query()->orderByDesc('is_default')->orderBy('name')->get()
            ->map(fn (Server $server): array => [
                'id' => $server->id,
                'name' => $server->name,
                'hostname' => $server->hostname,
                'isDefault' => $server->is_default,
                'roles' => $server->roleList(),
                'accounts' => $server->used(),
                'maxAccounts' => $server->max_accounts,
                'lastSeen' => $server->last_seen_at?->diffForHumans(),
                'workerInstalledAt' => $server->worker_installed_at?->diffForHumans(),
                'capacity' => $server->capacity,
                'pendingTasks' => DB::table('host_tasks')->where('server_id', $server->id)->where('status', 'pending')->count(),
            ])->values()->all();
    }
}
