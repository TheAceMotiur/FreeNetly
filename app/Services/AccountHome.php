<?php

namespace App\Services;

use App\Models\User;
use App\Models\Website;

/**
 * Gives a panel account the same shape as a cPanel account: one Linux user
 * with a home folder. Sites live in <home>/<domain>/public_html and the
 * account user owns them, so SFTP and SSH work with the account login.
 *
 * On a host where the panel is not root, the exact commands are returned as
 * pending, like every other host action.
 */
class AccountHome
{
    public function __construct(
        private readonly HostExecutor $host,
        private readonly CommandRunner $runner,
    ) {}

    /**
     * The home folder of an account, or /var/www for an administrator who
     * works as the server user.
     */
    public function path(User $user): string
    {
        if (filled($user->home_directory)) {
            return rtrim((string) $user->home_directory, '/');
        }

        return $user->isHostingAccount() ? '/home/'.$user->username : '/var/www';
    }

    public function documentRoot(User $user, string $domain): string
    {
        return $this->path($user).'/'.$domain.'/public_html';
    }

    /**
     * Create the Linux user, its home folder and public_html.
     *
     * @return array{status: string, detail: string, command?: string, output?: string, exit?: int}
     */
    public function provision(User $user): array
    {
        if (! $user->isHostingAccount()) {
            return $this->result('skipped', 'An administrator works as the server user, so no extra Linux user is made.');
        }

        $name = (string) $user->username;
        $home = '/home/'.$name;

        $commands = [
            ['/bin/sh', '-c', 'id -u '.escapeshellarg($name).' >/dev/null 2>&1 || useradd -m -d '.escapeshellarg($home).' -s /bin/bash '.escapeshellarg($name)],
            ['install', '-d', '-m', '0750', $home.'/public_html'],
            ['chown', '-R', $name.':'.$name, $home],
            ['chmod', 'o+x', $home],
        ];

        if (! $this->host->canManageHost()) {
            return $this->result(
                'pending',
                'Linux user '.$name.' with the home folder '.$home.' is queued for a root host. Run: '.$this->line($commands),
            );
        }

        foreach ($commands as $command) {
            $run = $this->runner->run($command, 60.0);

            if ($run['exit'] !== 0) {
                return $this->result('failed', 'Linux user '.$name.' was not created: '.$run['output'], $run);
            }
        }

        $user->forceFill([
            'home_directory' => $home,
            'system_user_at' => now(),
        ])->save();

        return $this->result('ok', 'Linux user '.$name.' and the home folder '.$home.' are ready.');
    }

    /**
     * Make sure the document root of a new site exists and belongs to the
     * account user, so the panel is not the owner of the site files.
     *
     * @return array{status: string, detail: string, command?: string, output?: string, exit?: int}
     */
    public function ensureSite(Website $website): array
    {
        $root = rtrim((string) $website->document_root, '/');

        if ($root === '' || ! str_starts_with($root, '/')) {
            return $this->result('skipped', 'The site has no document root on this server.');
        }

        $owner = $website->user;
        $commands = [['install', '-d', '-m', '0755', $root]];

        if ($owner instanceof User && $owner->isHostingAccount()) {
            $commands[] = ['chown', '-R', $owner->username.':'.$owner->username, $this->path($owner)];
        } elseif ($owner instanceof User) {
            $commands[] = ['chown', '-R', 'www-data:www-data', $root];
        }

        if (! $this->host->canManageHost()) {
            return $this->result(
                'pending',
                'The document root '.$root.' is queued for a root host. Run: '.$this->line($commands),
            );
        }

        foreach ($commands as $command) {
            $run = $this->runner->run($command, 60.0);

            if ($run['exit'] !== 0) {
                return $this->result('failed', 'The document root '.$root.' was not prepared: '.$run['output'], $run);
            }
        }

        return $this->result('ok', 'The document root '.$root.' is ready.');
    }

    /**
     * @param  array<int, array<int, string>>  $commands
     */
    private function line(array $commands): string
    {
        return implode(' && ', array_map(
            fn (array $command): string => $this->runner->describe($command),
            $commands,
        ));
    }

    /**
     * @param  array{command?: string, output?: string, exit?: int|null}  $run
     * @return array{status: string, detail: string, command?: string, output?: string, exit?: int}
     */
    private function result(string $status, string $detail, array $run = []): array
    {
        return array_filter([
            'status' => $status,
            'detail' => $detail,
            'command' => $run['command'] ?? null,
            'output' => $run['output'] ?? null,
            'exit' => $run['exit'] ?? null,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
