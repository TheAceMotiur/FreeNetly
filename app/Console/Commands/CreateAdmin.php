<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'panel:admin
        {--name= : Display name of the admin user}
        {--email= : Email used to log in}
        {--password= : Password. One is generated when empty}';

    protected $description = 'Create or update the panel admin user';

    public function handle(): int
    {
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Admin email'))));
        $name = (string) ($this->option('name') ?: 'Administrator');
        $password = (string) ($this->option('password') ?: Str::password(20, symbols: false));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('The email address is not valid.');

            return self::FAILURE;
        }

        if (strlen($password) < 8) {
            $this->error('The password must have at least 8 characters.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => $password],
        );

        $this->info('Admin user is ready.');
        $this->line('  Email:    '.$user->email);
        $this->line('  Password: '.$password);

        return self::SUCCESS;
    }
}
