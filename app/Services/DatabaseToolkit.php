<?php

namespace App\Services;

use App\Models\DatabaseInstance;
use App\Models\DatabaseUser;
use App\Models\HostTask;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Per-database users, dumps and the phpMyAdmin hand-off. A dump is a host
 * task because the database password stays on the host.
 */
class DatabaseToolkit
{
    public function __construct(private readonly HostTaskService $tasks) {}

    /**
     * @param  array{username: string, host?: string, privileges?: array<int, string>, password?: string|null}  $data
     */
    public function addUser(DatabaseInstance $database, User $actor, array $data): DatabaseUser
    {
        $username = Str::slug((string) $data['username'], '_');

        if ($username === '') {
            throw ValidationException::withMessages(['username' => 'Use letters and numbers for the user name.']);
        }

        $host = (string) ($data['host'] ?? 'localhost');
        $privileges = array_values(array_intersect(
            $data['privileges'] ?? ['SELECT', 'INSERT', 'UPDATE', 'DELETE'],
            ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER', 'INDEX', 'REFERENCES', 'LOCK TABLES'],
        ));

        if ($database->users()->where('username', $username)->where('host', $host)->exists()) {
            throw ValidationException::withMessages(['username' => 'This user already exists on the database.']);
        }

        $password = filled($data['password'] ?? null) ? (string) $data['password'] : Str::password(20, symbols: true);
        $this->tasks->queue($actor, 'database', 'Add database user '.$username, [
            'mysql -e '.escapeshellarg("CREATE USER '".$username."'@'".$host."' IDENTIFIED BY '".$password."'"),
            'mysql -e '.escapeshellarg('GRANT '.implode(', ', $privileges).' ON `'.$database->name."`.* TO '".$username."'@'".$host."'"),
            'mysql -e '.escapeshellarg('FLUSH PRIVILEGES'),
        ]);

        return DatabaseUser::query()->create([
            'database_id' => $database->id,
            'username' => $username,
            'host' => $host,
            'privileges' => $privileges,
            'password' => $password,
        ]);
    }

    public function removeUser(DatabaseUser $user, User $actor): HostTask
    {
        $name = $user->username;
        $host = $user->host;
        $user->delete();

        return $this->tasks->queue($actor, 'database', 'Drop database user '.$name, [
            'mysql -e '.escapeshellarg("DROP USER IF EXISTS '".$name."'@'".$host."'"),
            'mysql -e '.escapeshellarg('FLUSH PRIVILEGES'),
        ]);
    }

    public function dump(DatabaseInstance $database, User $actor): HostTask
    {
        $path = $this->dumpPath($database);
        File::ensureDirectoryExists(dirname($path), 0750, true);

        $database->forceFill(['dump_path' => $path])->save();

        return $this->tasks->queue($actor, 'database', 'Dump database '.$database->name, [
            'mysqldump --single-transaction --routines --triggers -u'.escapeshellarg($database->username).' -p'.escapeshellarg($database->password).' '.escapeshellarg($database->name).' > '.escapeshellarg($path),
            'chmod 600 '.escapeshellarg($path),
        ]);
    }

    public function restore(DatabaseInstance $database, User $actor): HostTask
    {
        $path = (string) $database->dump_path;

        if ($path === '' || ! is_file($path)) {
            throw ValidationException::withMessages(['database' => 'There is no dump file for this database yet.']);
        }

        return $this->tasks->queue($actor, 'database', 'Restore database '.$database->name, [
            'mysql -u'.escapeshellarg($database->username).' -p'.escapeshellarg($database->password).' '.escapeshellarg($database->name).' < '.escapeshellarg($path),
        ]);
    }

    public function dumpPath(DatabaseInstance $database): string
    {
        return storage_path('app/private/database-dumps/'.$database->id.'-'.$database->name.'.sql');
    }

    public function phpMyAdminUrl(DatabaseInstance $database, User $actor): string
    {
        return URL::temporarySignedRoute('databases.phpmyadmin', now()->addMinutes(5), [
            'database' => $database->id,
            'user' => $actor->id,
        ]);
    }

    /**
     * Tokens for a phpMyAdmin single sign-on hand-off. The panel sends a short
     * one-time token; phpMyAdmin must be set up to accept it.
     *
     * @return array{url: string, token: string}
     */
    public function handOff(DatabaseInstance $database): array
    {
        $token = Str::random(48);
        cache()->put('phpmyadmin:'.$token, $database->id, now()->addMinutes(2));

        $base = (string) config('panel.database_tools.phpmyadmin_url', '/phpmyadmin');
        $url = rtrim($base, '/').'/index.php?db='.urlencode($database->name).'&freenetly_token='.$token;

        return ['url' => $url, 'token' => $token];
    }
}
