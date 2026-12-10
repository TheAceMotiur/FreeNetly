<?php

namespace App\Http\Controllers;

use App\Enums\DatabaseEngine;
use App\Enums\ResourceStatus;
use App\Http\Requests\DatabaseInstanceRequest;
use App\Models\ActivityLog;
use App\Models\DatabaseInstance;
use App\Models\DatabaseUser;
use App\Services\AccountLimits;
use App\Services\DatabaseToolkit;
use App\Services\StackManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DatabaseInstanceController extends Controller
{
    public function __construct(
        private readonly StackManager $stacks,
        private readonly AccountLimits $limits,
        private readonly DatabaseToolkit $toolkit,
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
                'dumpAt' => $database->dump_at?->format('M j, Y H:i'),
                'hasDump' => filled($database->dump_path),
                'users' => $database->users->count(),
                'userRows' => $database->users->map(fn ($row): array => [
                    'id' => $row->id,
                    'username' => $row->username,
                    'host' => $row->host,
                    'privileges' => $row->privileges ?? [],
                ])->values(),
                'phpmyadminUrl' => $this->toolkit->phpMyAdminUrl($database, $user),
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

    public function dump(Request $request, DatabaseInstance $database): RedirectResponse
    {
        abort_unless($database->isVisibleTo($this->currentUser($request)), 403);
        $task = $this->toolkit->dump($database, $this->currentUser($request));

        return back()->with('success', 'Dump queued as host task #'.$task->id.'. The file lands in the panel storage.');
    }

    public function restore(Request $request, DatabaseInstance $database): RedirectResponse
    {
        abort_unless($database->isVisibleTo($this->currentUser($request)), 403);

        try {
            $task = $this->toolkit->restore($database, $this->currentUser($request));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Restore queued as host task #'.$task->id.'.');
    }

    public function storeUser(Request $request, DatabaseInstance $database): RedirectResponse
    {
        abort_unless($database->isVisibleTo($this->currentUser($request)), 403);

        $data = $request->validate([
            'username' => ['required', 'string', 'max:60'],
            'host' => ['nullable', 'string', 'max:64'],
            'privileges' => ['array'],
            'privileges.*' => ['string', 'max:20'],
            'password' => ['nullable', 'string', 'min:8', 'max:72'],
        ]);

        try {
            $this->toolkit->addUser($database, $this->currentUser($request), $data);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Database user '.$data['username'].' added.');
    }

    public function destroyUser(Request $request, DatabaseInstance $database, DatabaseUser $databaseUser): RedirectResponse
    {
        abort_unless($database->isVisibleTo($this->currentUser($request)), 403);
        abort_unless($databaseUser->database_id === $database->id, 404);

        $this->toolkit->removeUser($databaseUser, $this->currentUser($request));

        return back()->with('success', 'Database user removed.');
    }

    public function phpmyadmin(Request $request, DatabaseInstance $database): RedirectResponse
    {
        abort_unless($database->isVisibleTo($this->currentUser($request)), 403);
        $handOff = $this->toolkit->handOff($database);

        return redirect()->away($handOff['url']);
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
