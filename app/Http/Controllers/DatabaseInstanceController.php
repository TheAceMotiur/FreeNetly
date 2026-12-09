<?php

namespace App\Http\Controllers;

use App\Enums\DatabaseEngine;
use App\Enums\ResourceStatus;
use App\Http\Requests\DatabaseInstanceRequest;
use App\Models\ActivityLog;
use App\Models\DatabaseInstance;
use App\Services\AccountLimits;
use App\Services\StackManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class DatabaseInstanceController extends Controller
{
    public function __construct(
        private readonly StackManager $stacks,
        private readonly AccountLimits $limits,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->currentUser($request);
        $databases = DatabaseInstance::query()
            ->visibleTo($user)
            ->orderBy('name')
            ->get();
        $engines = $this->stacks->databaseEngines();

        return Inertia::render('databases/Index', [
            'databases' => $databases->map(fn (DatabaseInstance $database): array => [
                'id' => $database->id,
                'name' => $database->name,
                'engine' => $database->engine->value,
                'engineLabel' => $database->engine->label(),
                'username' => $database->username,
                'charset' => $database->charset,
                'sizeMb' => $database->size_mb,
                'status' => $database->status->value,
                'statusLabel' => $database->status->label(),
                'createdAt' => $database->created_at?->format('M j, Y'),
            ])->values(),
            'engines' => $engines,
            'stack' => $this->stacks->payload(),
            'charsets' => config('panel.database_charsets'),
            'totalSizeMb' => (int) $databases->sum('size_mb'),
            'limit' => $this->limits->row($user, 'databases'),
            'defaults' => [
                'engine' => $engines[0]['value'] ?? DatabaseEngine::Mysql->value,
                'charset' => 'utf8mb4',
                'status' => ResourceStatus::Active->value,
            ],
        ]);
    }

    public function store(DatabaseInstanceRequest $request): RedirectResponse
    {
        $user = $this->currentUser($request);

        $this->limits->ensure(
            $user,
            'databases',
            'name',
            'This account reached its database limit. Ask the administrator for more.',
        );

        $this->limits->ensureDisk($user, 'name');

        $generated = ! $request->filled('password');
        $password = $generated ? Str::password(18, symbols: true) : (string) $request->input('password');

        $database = DatabaseInstance::query()->create([
            ...$request->safe()->except('password'),
            'user_id' => $user->id,
            'password' => $password,
        ]);

        ActivityLog::record(
            'database.created',
            'Database '.$database->name.' was created.',
            $database,
            [],
            $user->email,
        );

        $response = to_route('databases.index')
            ->with('success', 'Database '.$database->name.' was provisioned on '.$database->engine->label().'.');

        return $generated ? $response->with('secret', $password) : $response;
    }

    public function update(DatabaseInstanceRequest $request, DatabaseInstance $database): RedirectResponse
    {
        $user = $this->currentUser($request);
        abort_unless($database->isVisibleTo($user), 403);

        $attributes = $request->safe()->except('password');

        if ($request->filled('password')) {
            $attributes['password'] = (string) $request->input('password');
        }

        $database->update($attributes);

        ActivityLog::record(
            'database.updated',
            'Database '.$database->name.' was updated.',
            $database,
            [],
            $user->email,
        );

        return to_route('databases.index')->with('success', 'Database '.$database->name.' was updated.');
    }

    public function destroy(Request $request, DatabaseInstance $database): RedirectResponse
    {
        $user = $this->currentUser($request);
        abort_unless($database->isVisibleTo($user), 403);

        $name = $database->name;
        $database->delete();

        ActivityLog::record(
            'database.deleted',
            'Database '.$name.' was dropped.',
            null,
            ['name' => $name],
            $user->email,
        );

        return to_route('databases.index')->with('success', 'Database '.$name.' was dropped.');
    }
}
