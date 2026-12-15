<?php

namespace App\Http\Controllers;

use App\Models\ManagedDatabase;
use App\Services\ManagedDatabases;
use App\Services\StorageUsage;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class DatabaseController extends Controller
{
    public function index(StorageUsage $usage): View
    {
        $user = request()->user();
        $databases = ManagedDatabase::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->latest()
            ->get();

        $sizes = [];
        $total = 0;

        foreach ($databases as $database) {
            $bytes = $usage->databaseBytes((string) $database->name);
            $sizes[$database->id] = $bytes;
            $total += $bytes;
        }

        return view('databases.index', compact('databases', 'sizes'))->with('totalBytes', $total);
    }

    public function store(Request $request, ManagedDatabases $manager): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:24', 'regex:/^[a-z][a-z0-9_]{1,24}$/'],
        ]);

        $name = $data['name'];
        $package = $request->user()->package;

        if ($package !== null && ManagedDatabase::where('user_id', $request->user()->id)->count() >= $package->mysql_databases) {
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
            'user_id' => $request->user()->id,
        ]);

        return redirect()->route('databases.index')->with('credentials', [
            'name' => $database->name,
            'username' => $database->username,
            'host' => (string) DB::connection(config('panel.database_connection'))->getConfig('host'),
            'password' => $password,
        ])->with('status', "The database {$name} is ready. Copy the password now: it is shown only once.");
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

        return redirect()->route('databases.index')->with('credentials', [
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

        try {
            $manager->drop($database->name, $database->username);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'MariaDB could not drop the database. Check that MariaDB runs, then try again.');
        }

        $database->delete();

        return redirect()->route('databases.index')->with('status', "The database {$database->name} and its user are dropped.");
    }
}
