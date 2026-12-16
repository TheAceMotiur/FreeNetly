<?php

namespace App\Http\Controllers;

use App\Models\DatabaseRemoteHost;
use App\Models\ManagedDatabase;
use App\Services\ManagedDatabases;
use App\Services\StorageUsage;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class DatabaseController extends Controller
{
    public function index(Request $request, StorageUsage $usage): View
    {
        $user = $request->user();
        $admin = $this->isAdminArea($request);
        $databases = ManagedDatabase::with('user')
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->latest()
            ->get();

        $sizes = [];
        $total = 0;

        foreach ($databases as $database) {
            $bytes = $usage->databaseBytes((string) $database->name);
            $sizes[$database->id] = $bytes;
            $total += $bytes;
        }

        return view('databases.index', compact('databases', 'sizes', 'admin'))
            ->with('totalBytes', $total)
            ->with('routePrefix', $this->routePrefix($request));
    }

    public function store(Request $request, ManagedDatabases $manager): RedirectResponse
    {
        return $this->createDatabase($request, $manager);
    }

    public function wizard(Request $request): View
    {
        return view('databases.wizard', [
            'admin' => $this->isAdminArea($request),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function wizardStore(Request $request, ManagedDatabases $manager): RedirectResponse
    {
        return $this->createDatabase($request, $manager);
    }

    public function password(Request $request, ManagedDatabase $database, ManagedDatabases $manager): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $database->user_id === $user->id, 403);

        try {
            $password = $manager->resetPassword($database->name);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'MariaDB could not change the password. Check that MariaDB runs, then try again.');
        }

        return redirect()->route($this->indexRoute($request))->with('credentials', [
            'name' => $database->name,
            'username' => $database->username,
            'host' => (string) DB::connection(config('panel.database_connection'))->getConfig('host'),
            'password' => $password,
        ])->with('status', "The password of the user {$database->username} is changed. Copy it now: it is shown only once. Your site keeps its data; change the password in its config file.");
    }

    public function destroy(Request $request, ManagedDatabase $database, ManagedDatabases $manager): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $database->user_id === $user->id, 403);

        $remoteHosts = $database->remoteHosts()->pluck('host')->all();

        try {
            foreach ($remoteHosts as $host) {
                $manager->dropRemoteHost($database->name, $host);
            }
            $manager->drop($database->name, $database->username);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'MariaDB could not drop the database. Check that MariaDB runs, then try again.');
        }

        $database->remoteHosts()->delete();
        $database->delete();

        return redirect()->route($this->indexRoute($request))->with('status', "The database {$database->name} and its user are dropped.");
    }

    public function remote(Request $request): View
    {
        $user = $request->user();
        $databases = ManagedDatabase::with('remoteHosts')
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('name')
            ->get();

        $remoteHosts = DatabaseRemoteHost::with('database')
            ->when(! $user->isAdmin(), fn ($query) => $query->whereHas(
                'database',
                fn ($inner) => $inner->where('user_id', $user->id),
            ))
            ->latest()
            ->get();

        return view('databases.remote', [
            'databases' => $databases,
            'remoteHosts' => $remoteHosts,
            'admin' => $this->isAdminArea($request),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function remoteStore(Request $request, ManagedDatabases $manager): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'database_id' => ['required', 'integer'],
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._:%-]+$/'],
        ]);

        $database = ManagedDatabase::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->find($data['database_id']);

        if (! $database) {
            return back()->withInput()->with('error', 'Choose one of your databases.');
        }

        $host = strtolower(trim($data['host']));

        if (! $manager->isValidRemoteHost($host)) {
            return back()->withInput()->with('error', 'Enter one remote IP address or host name. Use % for every address. Localhost is not a remote host.');
        }

        if ($database->remoteHosts()->where('host', $host)->exists()) {
            return back()->withInput()->with('error', "The host {$host} already has remote access to {$database->name}.");
        }

        try {
            $password = $manager->addRemoteHost($database->name, $host);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'MariaDB could not add the remote host. Check that MariaDB runs, then try again.');
        }

        $database->remoteHosts()->create(['host' => $host]);

        return redirect()->route($this->routePrefix($request).'.remote')->with('remote_credentials', [
            'database' => $database->name,
            'username' => $database->username,
            'host' => $host,
            'password' => $password,
        ])->with('status', "Remote access for {$host} is ready. Copy the password now: it is shown only once.");
    }

    public function remoteDestroy(Request $request, DatabaseRemoteHost $remoteHost, ManagedDatabases $manager): RedirectResponse
    {
        $user = $request->user();
        $database = $remoteHost->database;
        abort_unless($database !== null && ($user->isAdmin() || $database->user_id === $user->id), 403);

        try {
            $manager->dropRemoteHost($database->name, $remoteHost->host);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'MariaDB could not remove the remote host. Check that MariaDB runs, then try again.');
        }

        $host = $remoteHost->host;
        $remoteHost->delete();

        return redirect()->route($this->routePrefix($request).'.remote')->with('status', "Remote access for {$host} is removed.");
    }

    private function createDatabase(Request $request, ManagedDatabases $manager): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:24', 'regex:/^[a-z][a-z0-9_]{1,24}$/'],
        ]);

        $name = $data['name'];
        $user = $request->user();
        $package = $user->package;

        if (! $user->isAdmin() && $package !== null && ManagedDatabase::where('user_id', $user->id)->count() >= $package->mysql_databases) {
            return back()->withInput()->with('error', 'Your package allows '.$package->mysql_databases.' MySQL databases.');
        }

        if (ManagedDatabase::where('name', $name)->exists()) {
            return back()->withInput()->with('error', "The database {$name} already exists.");
        }

        try {
            $password = $manager->create($name);
        } catch (QueryException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'MariaDB could not create the database. Check that MariaDB runs, then try again.');
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The database could not be created. Check that MariaDB runs, then try again.');
        }

        $database = ManagedDatabase::create([
            'name' => $name,
            'username' => $manager->username($name),
            'user_id' => $user->id,
        ]);

        return redirect()->route($this->indexRoute($request))->with('credentials', [
            'name' => $database->name,
            'username' => $database->username,
            'host' => (string) DB::connection(config('panel.database_connection'))->getConfig('host'),
            'password' => $password,
        ])->with('status', "The database {$name} is ready. Copy the password now: it is shown only once.");
    }

    private function isAdminArea(Request $request): bool
    {
        return $request->routeIs('admin.*');
    }

    private function routePrefix(Request $request): string
    {
        return $this->isAdminArea($request) ? 'admin.databases' : 'databases';
    }

    private function indexRoute(Request $request): string
    {
        return $this->routePrefix($request).'.index';
    }
}
