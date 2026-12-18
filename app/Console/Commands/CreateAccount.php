<?php

namespace App\Console\Commands;

use App\Models\HostingPackage;
use App\Models\Website;
use App\Services\AccountManager;
use App\Support\Passwords;
use App\Support\Usernames;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class CreateAccount extends Command
{
    protected $signature = 'panel:account
        {domain : Primary domain of the account, for example example.com}
        {email : Login email of the account owner}
        {--name= : Display name. Defaults to the domain}
        {--username= : Login username. Defaults to the email name}
        {--password= : Password. One is generated when empty}
        {--package= : Package name. Defaults to the default package}';

    protected $description = 'Create a hosting account with a domain, a package and a login';

    public function handle(AccountManager $accounts): int
    {
        $domain = strtolower(trim((string) $this->argument('domain')));
        $email = strtolower(trim((string) $this->argument('email')));
        $password = (string) ($this->option('password') ?: Str::password(16, symbols: false));
        $name = (string) ($this->option('name') ?: $domain);
        $username = Usernames::normalize((string) $this->option('username'));

        $validator = Validator::make(
            ['domain' => $domain, 'email' => $email, 'password' => $password, 'name' => $name, 'username' => $username],
            [
                'domain' => ['required', 'string', 'max:253', 'regex:'.Website::DOMAIN_REGEX, 'unique:websites,domain'],
                'email' => ['required', 'email', 'max:190', 'unique:users,email'],
                'password' => Passwords::rules(),
                'name' => ['required', 'string', 'max:100'],
                'username' => Usernames::rules(false),
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $packageName = (string) $this->option('package');
        $package = $packageName !== ''
            ? HostingPackage::where('name', $packageName)->first()
            : HostingPackage::default();

        if (! $package instanceof HostingPackage) {
            $this->error($packageName !== '' ? "The package {$packageName} does not exist." : 'No hosting package exists.');

            return self::FAILURE;
        }

        try {
            $user = $accounts->create($package, $domain, $name, $email, $password, null, $username !== '' ? $username : null);
        } catch (Throwable $exception) {
            $this->error('The account could not be created: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Account is ready.');
        $this->line('  Domain:   '.$user->domain);
        $this->line('  Package:  '.$package->name);
        $this->line('  Username: '.$user->username);
        $this->line('  Email:    '.$user->email);
        $this->line('  Password: '.$password);

        return self::SUCCESS;
    }
}
