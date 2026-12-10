<?php

namespace App\Services;

use App\Models\AccountTransfer;
use App\Models\DatabaseInstance;
use App\Models\DatabaseUser;
use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\Server;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Move one account to another server: files, databases, mail, DNS and
 * certificates. The copy runs as one host task and the account stays on its
 * old server until the operator marks the move done.
 */
class AccountTransferService
{
    /**
     * @var array<int, string>
     */
    public const PARTS = ['files', 'database', 'mail', 'dns', 'ssl'];

    public function __construct(private readonly HostTaskService $tasks) {}

    /**
     * @param  array<int, string>  $parts
     * @return array{transfer: AccountTransfer, task: HostTask}
     */
    public function start(User $actor, User $account, Server $target, array $parts = [], string $mode = 'live'): array
    {
        if (! $actor->isAdmin()) {
            throw ValidationException::withMessages(['account' => 'Only an administrator can move an account.']);
        }

        if ($target->is($account->server)) {
            throw ValidationException::withMessages(['server' => 'The account is already on this server.']);
        }

        $parts = array_values(array_intersect($parts === [] ? self::PARTS : $parts, self::PARTS));

        if ($parts === []) {
            throw ValidationException::withMessages(['parts' => 'Choose at least one part to copy.']);
        }

        if (! in_array($mode, ['live', 'offline'], true)) {
            throw ValidationException::withMessages(['mode' => 'Use live or offline.']);
        }

        $manifest = $this->manifest($account, $parts, $target);

        $transfer = AccountTransfer::query()->create([
            'user_id' => $account->id,
            'from_server_id' => $account->server_id,
            'to_server_id' => $target->id,
            'mode' => $mode,
            'parts' => $parts,
            'manifest' => $manifest,
            'status' => 'queued',
        ]);

        $task = $this->tasks->queue(
            $actor,
            'transfer',
            'Move '.$account->email.' to '.$target->hostname,
            $this->commands($account, $target, $parts),
        );

        return ['transfer' => $transfer, 'task' => $task];
    }

    /**
     * The commands a move would run. Nothing is written and nothing is queued.
     *
     * @param  array<int, string>  $parts
     * @return array{target: string, mode: string, parts: array<int, string>, lines: array<int, string>}
     */
    public function preview(User $account, Server $target, array $parts = [], string $mode = 'live'): array
    {
        $parts = array_values(array_intersect($parts === [] ? self::PARTS : $parts, self::PARTS));

        return [
            'target' => (string) $target->hostname,
            'mode' => $mode,
            'parts' => $parts,
            'lines' => $this->commands($account, $target, $parts, true),
        ];
    }

    /**
     * Compare the plan of the move with what the account holds now, so a move
     * cannot close while a site, database or mailbox is missing.
     *
     * @return array{ok: bool, checks: array<int, array{label: string, expected: int, found: int, missing: array<int, string>, ok: bool}>, checked_at: string}
     */
    public function verify(AccountTransfer $transfer, User $actor): array
    {
        if (! $actor->isAdmin()) {
            throw ValidationException::withMessages(['transfer' => 'Only an administrator can check a move.']);
        }

        $account = $transfer->user;

        if (! $account instanceof User) {
            throw ValidationException::withMessages(['transfer' => 'The account of this move is gone.']);
        }

        $manifest = $transfer->manifest ?? [];
        $expected = [
            'Sites' => (array) ($manifest['domains'] ?? []),
            'Databases' => (array) ($manifest['databases'] ?? []),
            'Mailboxes' => (array) ($manifest['mailboxes'] ?? []),
        ];
        $found = [
            'Sites' => Website::query()->where('user_id', $account->id)->pluck('domain')->all(),
            'Databases' => DatabaseInstance::query()->where('user_id', $account->id)->pluck('name')->all(),
            'Mailboxes' => MailAccount::query()->where('user_id', $account->id)->pluck('email')->all(),
        ];
        $checks = [];

        foreach ($expected as $label => $names) {
            $missing = array_values(array_diff($names, $found[$label]));

            $checks[] = [
                'label' => $label,
                'expected' => count($names),
                'found' => count($found[$label]),
                'missing' => $missing,
                'ok' => $missing === [],
            ];
        }

        $result = [
            'ok' => collect($checks)->every(static fn (array $check): bool => $check['ok']),
            'checks' => $checks,
            'checked_at' => now()->toIso8601String(),
        ];

        $manifest['verification'] = $result;
        $transfer->forceFill(['manifest' => $manifest])->save();

        return $result;
    }

    public function complete(AccountTransfer $transfer, User $actor): AccountTransfer
    {
        if (! $actor->isAdmin()) {
            throw ValidationException::withMessages(['transfer' => 'Only an administrator can finish a move.']);
        }

        $verification = $this->verify($transfer, $actor);

        if (! $verification['ok']) {
            throw ValidationException::withMessages([
                'transfer' => 'Some parts of the account are missing on this server. Run the check and copy them before you finish the move.',
            ]);
        }

        $manifest = $transfer->manifest ?? [];
        $manifest['finished_at'] = now()->toIso8601String();
        $manifest['server'] = $transfer->target?->hostname;

        $transfer->forceFill([
            'status' => 'done',
            'completed_at' => now(),
            'manifest' => $manifest,
        ])->save();

        if ($transfer->to_server_id !== null) {
            $transfer->user?->forceFill(['server_id' => $transfer->to_server_id])->save();
        }

        app(Auditor::class)->record($actor, 'account.transferred', $transfer, ['to' => $transfer->to_server_id]);

        return $transfer;
    }

    public function cancel(AccountTransfer $transfer, User $actor): AccountTransfer
    {
        if (! $actor->isAdmin()) {
            throw ValidationException::withMessages(['transfer' => 'Only an administrator can cancel a move.']);
        }

        $transfer->forceFill(['status' => 'cancelled'])->save();

        return $transfer;
    }

    /**
     * @return Collection<int, AccountTransfer>
     */
    public function recent(User $actor, int $limit = 25): Collection
    {
        return AccountTransfer::query()
            ->when(! $actor->isAdmin(), fn ($query) => $query->where('user_id', $actor->id))
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function payload(User $actor): array
    {
        return $this->recent($actor)->map(fn (AccountTransfer $transfer): array => [
            'id' => $transfer->id,
            'account' => $transfer->user?->email,
            'target' => $transfer->target?->hostname,
            'parts' => $transfer->parts ?? [],
            'status' => $transfer->status,
            'at' => $transfer->created_at?->diffForHumans(),
        ])->values()->all();
    }

    /**
     * @param  array<int, string>  $parts
     * @return array<string, mixed>
     */
    private function manifest(User $account, array $parts, Server $target): array
    {
        return [
            'target' => $target->hostname,
            'parts' => $parts,
            'domains' => Website::query()->where('user_id', $account->id)->pluck('domain')->all(),
            'databases' => DatabaseInstance::query()->where('user_id', $account->id)->pluck('name')->all(),
            'mailboxes' => MailAccount::query()->where('user_id', $account->id)->pluck('email')->all(),
            'home' => '/home/'.($account->username ?: $account->id),
            'made_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<int, string>  $parts
     * @return array<int, string>
     */
    private function commands(User $account, Server $target, array $parts, bool $preview = false): array
    {
        $remote = 'root@'.$target->hostname.':';
        $lines = [];

        foreach (Website::query()->where('user_id', $account->id)->get() as $site) {
            if (in_array('files', $parts, true)) {
                $lines[] = 'rsync -a --delete '.escapeshellarg(rtrim($site->document_root, '/').'/')
                    .' '.escapeshellarg($remote.rtrim($site->document_root, '/').'/');
            }

            if (in_array('ssl', $parts, true)) {
                $lines[] = 'rsync -a --delete '.escapeshellarg('/etc/letsencrypt/live/'.$site->domain.'/')
                    .' '.escapeshellarg($remote.'/etc/letsencrypt/live/'.$site->domain.'/');
                $lines[] = 'rsync -a --delete '.escapeshellarg('/etc/letsencrypt/archive/'.$site->domain.'/')
                    .' '.escapeshellarg($remote.'/etc/letsencrypt/archive/'.$site->domain.'/');
            }
        }

        $username = $account->username ?: (string) $account->id;

        if (in_array('database', $parts, true)) {
            $databases = DatabaseInstance::query()->where('user_id', $account->id)->get();

            foreach ($databases as $database) {
                $lines[] = 'mysqldump --single-transaction --routines --triggers '.escapeshellarg($database->name)
                    .' | ssh '.escapeshellarg($target->hostname).' '.escapeshellarg('mysql '.$database->name);
            }

            $users = DatabaseUser::query()
                ->whereIn('database_id', $databases->pluck('id')->all())
                ->with('database')
                ->get();

            if ($users->isNotEmpty()) {
                if ($preview) {
                    $lines[] = '# the database users and their grants go into a root-only SQL file';
                } else {
                    $file = $this->sqlFile($users->all());
                    $lines[] = 'ssh '.escapeshellarg($target->hostname).' mysql < '.escapeshellarg($file);
                    $lines[] = 'rm -f '.escapeshellarg($file);
                }
            }
        }

        if (in_array('mail', $parts, true)) {
            $lines[] = 'rsync -a --delete '.escapeshellarg('/var/mail/'.$username.'/')
                .' '.escapeshellarg($remote.'/var/mail/'.$username.'/');
        }

        if (in_array('files', $parts, true)) {
            $lines[] = 'crontab -l -u '.escapeshellarg($username).' 2>/dev/null | ssh '.escapeshellarg($target->hostname)
                .' '.escapeshellarg('crontab -u '.$username.' -');
        }

        if (in_array('ssl', $parts, true)) {
            $dkim = rtrim((string) config('panel.mail.dkim_directory', '/etc/opendkim/keys'), '/');

            foreach (Website::query()->where('user_id', $account->id)->pluck('domain') as $domain) {
                $key = storage_path('app/private/mail/dkim/'.$domain.'.key');

                if (! is_file($key)) {
                    continue;
                }

                $lines[] = 'rsync -a '.escapeshellarg($key).' '.escapeshellarg($remote.$dkim.'/'.$domain.'/default.private');
            }
        }

        if (in_array('dns', $parts, true)) {
            $directory = rtrim((string) config('panel.dns.directory'), '/').'/';

            foreach (Website::query()->where('user_id', $account->id)->pluck('domain') as $domain) {
                $lines[] = 'rsync -a '.escapeshellarg($directory.$domain.'.zone')
                    .' '.escapeshellarg($remote.$directory.$domain.'.zone');
            }
        }

        return $lines;
    }

    /**
     * The database users and their grants, so the target server can answer the
     * same logins after the copy. The password stays in a file only root reads.
     *
     * @param  array<int, DatabaseUser>  $users
     */
    private function sqlFile(array $users): string
    {
        $directory = storage_path('app/private/transfers');

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $path = $directory.'/users-'.now()->format('YmdHis').'-'.count($users).'.sql';
        $sql = [];

        foreach ($users as $user) {
            $database = $user->database?->name;

            if ($database === null) {
                continue;
            }

            $host = $user->host ?: 'localhost';

            $sql[] = 'CREATE USER IF NOT EXISTS '.$this->sqlQuote($user->username.'@'.$host)
                .' IDENTIFIED BY '.$this->sqlQuote((string) $user->password);
            $sql[] = 'GRANT '.implode(', ', $user->privileges ?: ['SELECT', 'INSERT', 'UPDATE', 'DELETE'])
                .' ON `'.$database.'`.* TO '.$this->sqlQuote($user->username.'@'.$host);
        }

        $sql[] = 'FLUSH PRIVILEGES';

        file_put_contents($path, implode(";\n", $sql).";\n");
        @chmod($path, 0600);

        return $path;
    }

    private function sqlQuote(string $value): string
    {
        return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $value)."'";
    }
}
