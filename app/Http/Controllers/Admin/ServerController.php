<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Server;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ServerController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Servers', [
            'servers' => Server::query()
                ->withCount('accounts')
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get()
                ->map(fn (Server $server): array => [
                    'id' => $server->id,
                    'name' => $server->name,
                    'hostname' => $server->hostname,
                    'ip' => $server->ip,
                    'maxAccounts' => $server->max_accounts,
                    'notes' => $server->notes,
                    'isDefault' => $server->is_default,
                    'accounts' => (int) $server->getAttribute('accounts_count'),
                ])->values(),
            'summary' => [
                'servers' => Server::query()->count(),
                'accounts' => Server::query()->withCount('accounts')->get()->sum('accounts_count'),
                'full' => Server::query()->withCount('accounts')->get()
                    ->filter(fn (Server $server): bool => $server->max_accounts !== null
                        && (int) $server->getAttribute('accounts_count') >= $server->max_accounts)
                    ->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $server = Server::query()->create($data);

        if ($server->is_default) {
            $this->clearOtherDefaults($server);
        }

        $this->log($request, 'server.created', $server->name.' was added as a server.', $server);

        return to_route('admin.servers.index')->with('success', 'Server '.$server->name.' was added.');
    }

    public function update(Request $request, Server $server): RedirectResponse
    {
        $data = $this->validated($request, $server);
        $server->update($data);

        if ($server->is_default) {
            $this->clearOtherDefaults($server);
        }

        $this->log($request, 'server.updated', $server->name.' was changed.', $server);

        return to_route('admin.servers.index')->with('success', 'Server '.$server->name.' was saved.');
    }

    public function destroy(Request $request, Server $server): RedirectResponse
    {
        $accounts = $server->accounts()->count();

        if ($accounts > 0) {
            return back()->with(
                'error',
                $server->name.' still holds '.$accounts.' account(s). Move them to another server first.',
            );
        }

        $wasDefault = $server->is_default;
        $name = $server->name;
        $server->delete();

        if ($wasDefault) {
            Server::query()->orderBy('id')->first()?->update(['is_default' => true]);
        }

        $this->log($request, 'server.deleted', $name.' was deleted.', null);

        return to_route('admin.servers.index')->with('success', 'Server '.$name.' was deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Server $server = null): array
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:80',
                Rule::unique('servers', 'name')->ignore($server),
            ],
            'hostname' => [
                'required',
                'string',
                'max:253',
                Rule::unique('servers', 'hostname')->ignore($server),
            ],
            'ip' => ['nullable', 'ip', 'max:45'],
            'max_accounts' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:200'],
            'is_default' => ['boolean'],
        ]);

        return [
            ...$data,
            'max_accounts' => isset($data['max_accounts']) && $data['max_accounts'] !== '' ? (int) $data['max_accounts'] : null,
            'is_default' => $request->boolean('is_default'),
        ];
    }

    private function clearOtherDefaults(Server $server): void
    {
        Server::query()->whereKeyNot($server->id)->update(['is_default' => false]);
    }

    private function log(Request $request, string $action, string $description, ?Server $server): void
    {
        $actor = $this->currentUser($request);

        ActivityLog::record($action, $description, $server, [], $actor->email, $actor->id);
    }
}
