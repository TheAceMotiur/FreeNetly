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
                            {--name=Panel Admin : Display name}
                            {--password= : Password; one is generated when empty}';

    protected $description = 'Create an administrator, or give an existing account admin rights and a new password';

    public function handle(): int
    {
        $email = strtolower((string) $this->option('email'));
        $password = (string) ($this->option('password') ?: Str::password(16, symbols: true));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $user = User::query()->create([
                'name' => (string) $this->option('name'),
                'email' => $email,
                'password' => $password,
                'role' => UserRole::Admin,
            ]);

            $this->info('Created administrator '.$email.'.');
        } else {
            $user->forceFill([
                'name' => (string) $this->option('name'),
                'password' => $password,
                'role' => UserRole::Admin,
                'suspended_at' => null,
            ])->save();

            $this->info('Promoted '.$email.' to administrator and set a new password.');
        }

        $this->line('  E-mail: '.$email);
        $this->line('  Password: '.$password);
        $this->line('Sign in at /login and change it on the account page.');

        return self::SUCCESS;
    }
}
