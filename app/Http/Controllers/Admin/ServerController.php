<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\WhmPackage;
use App\Services\FreeNetlyClient;
use App\Services\ServerAllocator;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ServerController extends Controller
{
    public function index(ServerAllocator $allocator): View
    {
        $groups = ServerGroup::with([
            'servers' => fn ($query) => $query->orderBy('priority')->orderBy('id'),
            'plans' => fn ($query) => $query->orderBy('name'),
        ])->orderBy('name')->get();

        $servers = Server::with('group')->orderBy('server_group_id')->orderBy('priority')->orderBy('id')->get();

        $usage = [];
        $full = 0;

        foreach ($servers as $server) {
            $used = $allocator->used($server);
            $max = $server->hasQuota() ? $server->max_accounts : null;

            $usage[$server->id] = [
                'used' => $used,
                'max' => $max,
                'percent' => $max ? min(100, (int) round($used / $max * 100)) : null,
                'full' => $allocator->serverFull($server),
            ];

            if ($usage[$server->id]['full']) {
                $full++;
            }
        }

        $groupUsage = [];

        foreach ($groups as $group) {
            $used = $allocator->groupUsed($group);
            $max = $group->hasQuota() ? $group->max_accounts : null;

            $groupUsage[$group->id] = [
                'used' => $used,
                'max' => $max,
                'percent' => $max ? min(100, (int) round($used / $max * 100)) : null,
                'full' => $allocator->groupFull($group),
            ];
        }

        return view('admin.servers.index', [
            'groups' => $groups,
            'servers' => $servers,
            'usage' => $usage,
            'groupUsage' => $groupUsage,
            'fullCount' => $full,
            'defaultPanel' => app(FreeNetlyClient::class),
        ]);
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $group = ServerGroup::create($this->groupData($request));

        Activity::log('server_group.created', 'Created server group "'.$group->name.'".', ['group_id' => $group->id]);

        return back()->with('status', 'Server group "'.$group->name.'" is created.');
    }

    public function updateGroup(Request $request, ServerGroup $group): RedirectResponse
    {
        $old = $group->only(['name', 'description', 'max_accounts', 'is_active']);
        $group->update($this->groupData($request, $group));

        Activity::log('server_group.updated', 'Updated server group "'.$group->name.'".', ['group_id' => $group->id], Activity::changes($old, $group->fresh()->only(['name', 'description', 'max_accounts', 'is_active'])));

        return back()->with('status', 'Server group "'.$group->name.'" is saved.');
    }

    public function destroyGroup(ServerGroup $group): RedirectResponse
    {
        $name = $group->name;

        Server::where('server_group_id', $group->id)->update(['server_group_id' => null]);
        HostingPlan::where('server_group_id', $group->id)->update(['server_group_id' => null]);
        $group->delete();

        Activity::log('server_group.deleted', 'Deleted server group "'.$name.'".');

        return back()->with('status', 'Server group "'.$name.'" is deleted. Its servers and plans now use "Any server".');
    }

    public function store(Request $request): RedirectResponse
    {
        $server = Server::create($this->serverData($request));

        Activity::log('server.created', 'Added hosting server "'.$server->name.'".', ['server_id' => $server->id]);

        return redirect()->route('admin.servers.index')
            ->with('status', 'Server "'.$server->name.'" is added. Use "Test connection" to check it, then "Sync packages".');
    }

    public function update(Request $request, Server $server): RedirectResponse
    {
        $old = $server->only(['server_group_id', 'name', 'driver', 'base_url', 'username', 'insecure', 'is_active', 'priority', 'max_accounts']);

        $server->update($this->serverData($request, $server));

        Activity::log('server.updated', 'Updated hosting server "'.$server->name.'".', ['server_id' => $server->id], Activity::changes($old, $server->fresh()->only(array_keys($old))));

        return back()->with('status', 'Server "'.$server->name.'" is saved.');
    }

    public function destroy(Server $server): RedirectResponse
    {
        $accountCount = $server->accounts()->count();

        if ($accountCount > 0) {
            return back()->with('error', 'Server "'.$server->name.'" still has '.$accountCount.' account(s). Move or remove them first, or turn the server off instead.');
        }

        $name = $server->name;
        WhmPackage::where('server_id', $server->id)->delete();
        $server->delete();

        Activity::log('server.deleted', 'Deleted hosting server "'.$name.'".');

        return back()->with('status', 'Server "'.$name.'" is deleted.');
    }

    public function test(Server $server): RedirectResponse
    {
        $client = FreeNetlyClient::forServer($server);

        if (! $client->configured()) {
            return back()->with('error', 'Add the panel URL and either the API token or the WHM username and password for "'.$server->name.'" first.');
        }

        try {
            $accounts = $client->accounts();
            $message = 'Connection works for '.$server->name.' ('.$client->modeLabel().'). '.count($accounts).' account(s) found.';

            $server->update([
                'last_checked_at' => now(),
                'last_check_ok' => true,
                'last_check_message' => $message,
            ]);

            Activity::log('server.tested', 'Server "'.$server->name.'" connection works.', ['server_id' => $server->id]);

            return back()->with('status', $message);
        } catch (IntegrationException $exception) {
            $server->update([
                'last_checked_at' => now(),
                'last_check_ok' => false,
                'last_check_message' => $exception->getMessage(),
            ]);

            return back()->with('error', 'Connection failed for '.$server->name.'. '.$exception->getMessage());
        }
    }

    public function syncPackages(Server $server): RedirectResponse
    {
        $client = FreeNetlyClient::forServer($server);

        if (! $client->configured()) {
            return back()->with('error', 'Connect server "'.$server->name.'" first.');
        }

        try {
            $rows = $client->packages();
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Package sync failed for '.$server->name.'. '.$exception->getMessage());
        }

        $names = [];

        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $remoteId = trim((string) ($row['id'] ?? $name));

            if ($name === '') {
                continue;
            }

            WhmPackage::updateOrCreate(
                ['server_id' => $server->id, 'name' => $name],
                ['remote_id' => $remoteId]
            );
            $names[] = $name;
        }

        if ($names !== []) {
            WhmPackage::where('server_id', $server->id)->whereNotIn('name', $names)->delete();
        }

        Activity::log('server.packages', 'Synced '.count($names).' package(s) from server "'.$server->name.'".', ['server_id' => $server->id]);

        if ($names === []) {
            return back()->with('status', 'Server "'.$server->name.'" returned no hosting packages. Create the packages on the panel first, then sync again.');
        }

        return back()->with('status', 'Synced '.count($names).' package(s) from '.$server->name.': '.implode(', ', $names).'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function groupData(Request $request, ?ServerGroup $group = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('server_groups', 'name')->ignore($group?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'max_accounts' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => trim($data['name']),
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'max_accounts' => $this->quota($data['max_accounts'] ?? null),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serverData(Request $request, ?Server $server = null): array
    {
        $data = $request->validate([
            'server_group_id' => ['nullable', 'integer', 'exists:server_groups,id'],
            'name' => ['required', 'string', 'max:100'],
            'driver' => ['nullable', 'in:freenetly,whm'],
            'base_url' => ['required', 'url', 'max:255'],
            'username' => ['nullable', 'string', 'max:120'],
            'password' => ['nullable', 'string', 'max:500'],
            'token' => ['nullable', 'string', 'max:500'],
            'insecure' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'max_accounts' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $fields = [
            'server_group_id' => $data['server_group_id'] ?? null,
            'name' => trim($data['name']),
            'driver' => $data['driver'] ?? 'freenetly',
            'base_url' => rtrim(trim($data['base_url']), '/'),
            'username' => trim((string) ($data['username'] ?? '')) ?: null,
            'insecure' => $request->boolean('insecure'),
            'is_active' => $request->boolean('is_active'),
            'priority' => (int) ($data['priority'] ?? 0),
            'max_accounts' => $this->quota($data['max_accounts'] ?? null),
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ];

        // Keep the saved secret when the field is left empty on edit.
        if (! $server || trim((string) ($data['password'] ?? '')) !== '') {
            $fields['password'] = trim((string) ($data['password'] ?? '')) ?: null;
        }

        if (! $server || trim((string) ($data['token'] ?? '')) !== '') {
            $fields['token'] = trim((string) ($data['token'] ?? '')) ?: null;
        }

        return $fields;
    }

    /**
     * 0 or empty means no quota.
     */
    private function quota(mixed $value): ?int
    {
        $quota = (int) ($value ?? 0);

        return $quota > 0 ? $quota : null;
    }
}
