<?php

namespace App\Services;

use App\Models\DatabaseInstance;
use App\Models\DatabaseUser;
use App\Models\HostTask;
use App\Models\RemoteMysqlHost;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Allow a developer to reach the databases from a fixed address, and narrow
 * what a database user may do. Both become host tasks.
 */
class RemoteDatabase
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly DatabaseToolkit $toolkit,
    ) {}

    public function allow(User $actor, string $host, ?string $note = null): HostTask
    {
        $host = $this->validHost($host);

        if (RemoteMysqlHost::query()->where('user_id', $actor->id)->where('host', $host)->exists()) {
            throw ValidationException::withMessages(['host' => 'This address is already allowed.']);
        }

        RemoteMysqlHost::query()->create([
            'user_id' => $actor->id,
            'host' => $host,
            'note' => $note,
        ]);

        $sql = [];

        foreach ($this->databaseUsers($actor) as $user) {
            $login = $user->username.'@'.$host;

            $sql[] = 'CREATE USER IF NOT EXISTS '.$this->sqlLiteral($login)
                .' IDENTIFIED BY '.$this->sqlLiteral((string) $user->password);
            $sql[] = 'GRANT '.$this->privilegeList($user)
                .' ON `'.$user->database?->name.'`.* TO '.$this->sqlLiteral($login);
        }

        return $this->queueSql(
            $actor,
            'Allow remote database access from '.$host,
            $sql,
            ['ufw allow from '.escapeshellarg($host).' to any port 3306 proto tcp'],
        );
    }

    public function revoke(User $actor, RemoteMysqlHost $host): HostTask
    {
        if ((int) $host->user_id !== $actor->id && ! $actor->isAdmin()) {
            throw ValidationException::withMessages(['host' => 'This address is not yours to remove.']);
        }

        $address = $host->host;
        $host->delete();

        $sql = [];

        foreach ($this->databaseUsers($actor) as $user) {
            $sql[] = 'DROP USER IF EXISTS '.$this->sqlLiteral($user->username.'@'.$address);
        }

        return $this->queueSql(
            $actor,
            'Remove remote database access for '.$address,
            $sql,
            ['ufw delete allow from '.escapeshellarg($address).' to any port 3306 proto tcp'],
        );
    }

    /**
     * @param  array<int, string>  $privileges
     */
    public function privileges(DatabaseUser $user, User $actor, array $privileges): DatabaseUser
    {
        if ((int) $user->database?->user_id !== $actor->id && ! $actor->isAdmin()) {
            throw ValidationException::withMessages(['privileges' => 'This user is not yours to change.']);
        }

        $allowed = ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER', 'INDEX', 'REFERENCES', 'LOCK TABLES'];
        $list = array_values(array_intersect(
            array_map(static fn (string $value): string => strtoupper(trim($value)), $privileges),
            $allowed,
        ));

        if ($list === []) {
            throw ValidationException::withMessages(['privileges' => 'Keep at least one privilege.']);
        }

        $user->forceFill(['privileges' => $list])->save();

        $target = '`'.$user->database?->name.'`.*';
        $login = $this->sqlLiteral($user->username.'@'.($user->host ?: 'localhost'));

        $this->queueSql($actor, 'Set privileges on '.$user->username, [
            'REVOKE ALL PRIVILEGES ON '.$target.' FROM '.$login,
            'GRANT '.implode(', ', $list).' ON '.$target.' TO '.$login,
            'FLUSH PRIVILEGES',
        ]);

        return $user;
    }

    /**
     * Write the SQL to a file only root can read, then run it. The password is
     * never part of a shell string, so it cannot show up in the process list.
     *
     * @param  array<int, string>  $statements
     * @param  array<int, string>  $leading
     */
    private function queueSql(User $actor, string $label, array $statements, array $leading = []): HostTask
    {
        $directory = storage_path('app/private/sql');

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $path = $directory.'/'.Str::random(20).'.sql';
        file_put_contents($path, $statements === [] ? '' : implode(";\n", $statements).";\n");
        @chmod($path, 0600);

        $commands = $leading;
        $commands[] = 'mysql < '.escapeshellarg($path);
        $commands[] = 'rm -f '.escapeshellarg($path);

        return $this->tasks->queue($actor, 'database', $label, $commands);
    }

    private function sqlLiteral(string $value): string
    {
        return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $value)."'";
    }

    private function privilegeList(DatabaseUser $user): string
    {
        $list = $user->privileges ?: ['SELECT', 'INSERT', 'UPDATE', 'DELETE'];

        return implode(', ', array_map('strval', $list));
    }

    /**
     * @return Collection<int, RemoteMysqlHost>
     */
    public function hosts(User $actor): Collection
    {
        return RemoteMysqlHost::query()->where('user_id', $actor->id)->orderBy('host')->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function payload(User $actor): array
    {
        return $this->hosts($actor)->map(fn (RemoteMysqlHost $host): array => [
            'id' => $host->id,
            'host' => $host->host,
            'note' => $host->note,
            'added' => $host->created_at?->diffForHumans(),
        ])->values()->all();
    }

    /**
     * @return \Illuminate\Support\Collection<int, DatabaseUser>
     */
    private function databaseUsers(User $actor): \Illuminate\Support\Collection
    {
        $ids = DatabaseInstance::query()
            ->when(! $actor->isAdmin(), fn ($query) => $query->where('user_id', $actor->id))
            ->pluck('id')
            ->all();

        return DatabaseUser::query()->with('database')->whereIn('database_id', $ids)->get();
    }

    private function validHost(string $host): string
    {
        $host = trim($host);

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $host;
        }

        if (preg_match('#^(\d{1,3}\.){3}\d{1,3}/\d{1,2}$#', $host) === 1 || preg_match('#^[0-9a-f:]+/\d{1,3}$#i', $host) === 1) {
            return $host;
        }

        throw ValidationException::withMessages(['host' => 'Use one IP address, such as 203.0.113.10.']);
    }
}
