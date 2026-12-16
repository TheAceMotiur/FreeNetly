<?php

namespace App\Http\Controllers;

use App\Models\DatabaseBackup;
use App\Models\DatabaseRemoteHost;
use App\Models\ManagedDatabase;
use App\Services\Audit;
use App\Services\BackupService;
use App\Services\ManagedDatabases;
use App\Services\StorageUsage;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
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

        $bytesByName = $usage->databaseSizes($databases->pluck('name')->all());
        $sizes = [];
        $total = 0;

        foreach ($databases as $database) {
            $bytes = (int) ($bytesByName[$database->name] ?? 0);
            $sizes[$database->id] = $bytes;
            $total += $bytes;
        }

        $backups = DatabaseBackup::with('database')
            ->when(! $user->isAdmin(), fn ($query) => $query->whereHas(
                'database',
                fn ($inner) => $inner->where('user_id', $user->id),
            ))
            ->latest()
            ->limit(50)
            ->get();

        return view('databases.index', compact('databases', 'sizes', 'admin', 'backups'))
            ->with('totalBytes', $total)
            ->with('routePrefix', $this->routePrefix($request));
    }

    public function store(Request $request, ManagedDatabases $manager): RedirectResponse
    {
        return $this->createDatabase($request, $manager, $this->indexRoute($request));
    }

    public function wizard(Request $request): View
    {
        $user = $request->user();

        $databases = ManagedDatabase::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('name')
            ->get();

        return view('databases.wizard', [
            'admin' => $this->isAdminArea($request),
            'routePrefix' => $this->routePrefix($request),
            'databases' => $databases,
            'dbHost' => $this->databaseHost(),
        ]);
    }

    public function wizardStore(Request $request, ManagedDatabases $manager): RedirectResponse
    {
        return $this->createDatabase($request, $manager, $this->routePrefix($request).'.wizard');
    }

    public function password(Request $request, ManagedDatabase $database, ManagedDatabases $manager): RedirectResponse
    {
        $this->authorizeDatabase($request, $database);

        try {
            $password = $manager->resetPassword($database->name);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'MariaDB could not change the password. Check that MariaDB runs, then try again.');
        }

        Audit::log('database.password', 'Changed the password of database user '.$database->username.' for '.$database->name);

        return redirect()->route($this->indexRoute($request))->with('credentials', [
            'name' => $database->name,
            'username' => $database->username,
            'host' => $this->databaseHost(),
            'password' => $password,
        ])->with('status', "The password of the user {$database->username} is changed. Copy it now: it is shown only once. Your site keeps its data; change the password in its config file.");
    }

    public function destroy(Request $request, ManagedDatabase $database, ManagedDatabases $manager, BackupService $backups): RedirectResponse
    {
        $this->authorizeDatabase($request, $database);

        $name = $database->name;
        $username = $database->username;
        $ownerId = $database->user_id;
        $remoteHosts = $database->remoteHosts()->pluck('host')->all();

        try {
            foreach ($remoteHosts as $host) {
                $manager->dropRemoteHost($name, $host);
            }
            $manager->drop($name, $username);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'MariaDB could not drop the database. Check that MariaDB runs, then try again.');
        }

        foreach ($database->backups()->get() as $backup) {
            $backups->deleteDatabaseBackup($backup);
        }

        $database->remoteHosts()->delete();
        $database->delete();

        try {
            $manager->dropPhpMyAdminCredentials($ownerId);
        } catch (Throwable $exception) {
            report($exception);
        }

        Audit::log('database.delete', 'Dropped database '.$name.' and its user '.$username);

        return redirect()->route($this->indexRoute($request))->with('status', "The database {$name} and its user are dropped.");
    }

    public function backup(Request $request, ManagedDatabase $database, BackupService $backups): RedirectResponse
    {
        $this->authorizeDatabase($request, $database);

        try {
            $backup = $backups->createDatabaseBackup($database);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'The database backup failed: '.$exception->getMessage());
        }

        Audit::log('database.backup', 'Backed up database '.$database->name.' to '.$backup->filename);

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'The database '.$database->name.' is backed up: '.$backup->filename);
    }

    public function backupDownload(Request $request, DatabaseBackup $databaseBackup): BinaryFileResponse
    {
        $this->authorizeDatabaseBackup($request, $databaseBackup);

        abort_unless(is_file($databaseBackup->path()), 404, 'The backup file is gone.');

        return response()->download($databaseBackup->path(), $databaseBackup->filename);
    }

    public function backupRestore(Request $request, DatabaseBackup $databaseBackup, BackupService $backups): RedirectResponse
    {
        $database = $this->authorizeDatabaseBackup($request, $databaseBackup);

        try {
            $backups->restoreDatabaseBackup($databaseBackup);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'The database restore failed: '.$exception->getMessage());
        }

        Audit::log('database.restore', 'Restored database '.$database->name.' from '.$databaseBackup->filename);

        return back()->with('status', 'The database '.$database->name.' is back from '.$databaseBackup->filename.'.');
    }

    public function backupOffsite(Request $request, DatabaseBackup $databaseBackup, BackupService $backups): RedirectResponse
    {
        $database = $this->authorizeDatabaseBackup($request, $databaseBackup);

        try {
            $backups->copyDatabaseOffsite($databaseBackup);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'The off-site copy failed: '.$exception->getMessage());
        }

        Audit::log('database.backup.offsite', 'Copied database backup '.$databaseBackup->filename.' off-site');

        return back()->with('status', 'The database backup '.$databaseBackup->filename.' is copied off-site.');
    }

    public function backupDestroy(Request $request, DatabaseBackup $databaseBackup, BackupService $backups): RedirectResponse
    {
        $database = $this->authorizeDatabaseBackup($request, $databaseBackup);
        $filename = $databaseBackup->filename;

        $backups->deleteDatabaseBackup($databaseBackup);

        Audit::log('database.backup.delete', 'Deleted database backup '.$filename.' of '.$database->name);

        return back()->with('status', 'The database backup '.$filename.' is deleted.');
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
            'mysqlHost' => $this->mysqlHost($request),
            'mysqlPort' => $this->mysqlPort(),
        ]);
    }

    public function remoteStore(Request $request, ManagedDatabases $manager): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'database_id' => ['required', 'integer'],
            'host' => ['required', 'string', 'max:253', 'regex:/^[A-Za-z0-9.:%-]+$/'],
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

        if ($host === '%' && ! $request->boolean('confirm_wildcard')) {
            return back()->withInput()->with('error', 'Tick the box to confirm that every address may connect.');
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

        Audit::log('database.remote.add', 'Allowed remote host '.$host.' for database '.$database->name);

        return redirect()->route($this->routePrefix($request).'.remote')->with('remote_credentials', [
            'database' => $database->name,
            'username' => $database->username,
            'host' => $host,
            'server' => $this->mysqlHost($request),
            'port' => $this->mysqlPort(),
            'password' => $password,
        ])->with('status', "Remote access for {$host} is ready. Copy the password now: it is shown only once.");
    }

    public function remoteDestroy(Request $request, DatabaseRemoteHost $remoteHost, ManagedDatabases $manager): RedirectResponse
    {
        $user = $request->user();
        $database = $remoteHost->database;
        abort_unless($database !== null && ($user->isAdmin() || $database->user_id === $user->id), 403);

        $host = $remoteHost->host;

        try {
            $manager->dropRemoteHost($database->name, $host);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'MariaDB could not remove the remote host. Check that MariaDB runs, then try again.');
        }

        $remoteHost->delete();

        Audit::log('database.remote.remove', 'Removed remote host '.$host.' for database '.$database->name);

        return redirect()->route($this->routePrefix($request).'.remote')->with('status', "Remote access for {$host} is removed.");
    }

    private function createDatabase(Request $request, ManagedDatabases $manager, string $redirectRoute): RedirectResponse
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

        Audit::log('database.create', 'Created database '.$name.' with user '.$database->username);

        return redirect()->route($redirectRoute)->with('credentials', [
            'name' => $database->name,
            'username' => $database->username,
            'host' => $this->databaseHost(),
            'password' => $password,
        ])->with('status', "The database {$name} is ready. Copy the password now: it is shown only once.");
    }

    private function authorizeDatabase(Request $request, ManagedDatabase $database): void
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $database->user_id === $user->id, 403);
    }

    private function authorizeDatabaseBackup(Request $request, DatabaseBackup $backup): ManagedDatabase
    {
        $database = $backup->database;
        abort_unless($database !== null, 404);

        $this->authorizeDatabase($request, $database);

        return $database;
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

    private function databaseHost(): string
    {
        return (string) DB::connection(config('panel.database_connection'))->getConfig('host');
    }

    private function mysqlHost(Request $request): string
    {
        $configured = trim((string) config('panel.dns_ip'));

        return $configured !== '' ? $configured : $request->getHost();
    }

    private function mysqlPort(): string
    {
        $port = config('database.connections.'.config('panel.database_connection').'.port');

        return (string) ($port ?: '3306');
    }
}
