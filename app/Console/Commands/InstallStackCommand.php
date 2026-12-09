<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\StackInstall;
use App\Models\User;
use App\Services\StackInstaller;
use App\Services\StackManager;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class InstallStackCommand extends Command
{
    protected $signature = 'panel:install
                            {--install-id= : Continue an install record created by the panel}';

    protected $description = 'Install the Apache + Nginx hybrid stack and move every website onto it';

    public function handle(StackInstaller $installer, StackManager $stacks): int
    {
        $id = $this->option('install-id');

        if ($id !== null) {
            $existing = StackInstall::query()->find((int) $id);

            if ($existing === null) {
                $this->error('Install #'.$id.' does not exist.');

                return self::FAILURE;
            }

            $install = $installer->resume($existing);
        } else {
            $this->info('Installing the Apache + Nginx hybrid stack…');
            $install = $installer->run();
        }

        $this->table(
            ['Step', 'Status', 'Detail'],
            array_map(static fn (array $step): array => [$step['label'], $step['status'], $step['detail']], $install->steps),
        );

        foreach ($install->steps as $step) {
            if (isset($step['output']) && $step['output'] !== '') {
                $this->newLine();
                $this->line('<comment>'.$step['label'].'</comment> '.($step['command'] ?? ''));
                $this->line($step['output']);
            }
        }

        if (! $install->succeeded()) {
            $this->error($install->message ?? 'Install did not complete.');

            return self::FAILURE;
        }

        $this->info('Done. '.$install->converted.' website(s) moved, '.$install->realigned.' PHP version(s) aligned to '.$stacks->runtimeVersion().'.');

        $this->ensureAdministrator();

        return self::SUCCESS;
    }

    /**
     * The panel needs one way in. When no account exists yet, create the first
     * administrator and print the password once for the operator.
     */
    private function ensureAdministrator(): void
    {
        if (User::query()->exists()) {
            return;
        }

        $password = Str::password(16, symbols: true);

        User::query()->create([
            'name' => 'Panel Admin',
            'email' => 'admin@freenetly.local',
            'password' => $password,
            'role' => UserRole::Admin,
        ]);

        $this->newLine();
        $this->line('<comment>First administrator created</comment>');
        $this->line('  E-mail: admin@freenetly.local');
        $this->line('  Password: '.$password);
        $this->line('Sign in at /login and change the password on the account page.');
    }
}
