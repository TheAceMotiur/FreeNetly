<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateAdminCommand extends Command
{
    protected $signature = 'panel:admin
                            {--email=admin@freenetly.local : E-mail of the administrator}
                            {--username= : Login name; the server user when empty}
                            {--name=Panel Admin : Display name}
                            {--password= : Password; one is generated when empty}';

    protected $description = 'Create an administrator, or give an existing account admin rights and a new password';

    public function handle(): int
    {
        $email = strtolower((string) $this->option('email'));
        $username = strtolower((string) ($this->option('username') ?: $this->serverUser()));
        $password = (string) ($this->option('password') ?: Str::password(16, symbols: true));

        $user = User::query()
            ->where('email', $email)
            ->orWhere('username', $username)
            ->first();

        if ($user === null) {
            $user = User::query()->create([
                'name' => (string) $this->option('name'),
                'email' => $email,
                'username' => $username,
                'password' => $password,
                'role' => UserRole::Admin,
            ]);

            $this->info('Created administrator '.$username.'.');
        } else {
            $user->forceFill([
                'name' => (string) $this->option('name'),
                'username' => $username,
                'password' => $password,
                'role' => UserRole::Admin,
                'suspended_at' => null,
            ])->save();

            $this->info('Promoted '.$username.' to administrator and set a new password.');
        }

        $this->line('  Username: '.$username);
        $this->line('  E-mail: '.$email);
        $this->line('  Password: '.$password);
        $this->line('Sign in at /login and change it on the account page.');

        return self::SUCCESS;
    }

    /**
     * The user that runs the command, usually root on a server.
     */
    private function serverUser(): string
    {
        if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
            $account = posix_getpwuid(posix_geteuid());

            if (is_array($account) && isset($account['name'])) {
                return (string) $account['name'];
            }
        }

        return 'root';
    }
}
