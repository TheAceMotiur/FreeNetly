<?php

namespace Database\Seeders;

use App\Enums\DatabaseEngine;
use App\Enums\FtpProtocol;
use App\Enums\ResourceStatus;
use App\Enums\UserRole;
use App\Enums\WebServerEngine;
use App\Models\DatabaseInstance;
use App\Models\FtpAccount;
use App\Models\MailAccount;
use App\Models\Plan;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PanelSeeder extends Seeder
{
    public function run(): void
    {
        $starter = $this->plan('Starter', 'Small sites and a few mailboxes.', 3, 2, 5, 2, 2048);
        $business = $this->plan('Business', 'A normal company site with room to grow.', 10, 20, 50, 10, 20480);
        $agency = $this->plan('Agency', 'Many client sites on one account.', 50, 100, 200, 50, 102400);

        $admin = $this->account('admin@freenetly.test', 'Panel Admin', UserRole::Admin);
        $maya = $this->account('maya@freenetly.test', 'Maya Chen', plan: $business);
        $owen = $this->account('owen@freenetly.test', 'Owen Feld', plan: $starter);
        $priya = $this->account('priya@freenetly.test', 'Priya Raman', plan: $agency);
        $noah = $this->account('noah@freenetly.test', 'Noah Beck', plan: $starter);

        $resellerPlan = Plan::query()->updateOrCreate(
            ['name' => 'Reseller'],
            [
                'notes' => 'Sold to resellers. Gives a client pool and a generous account.',
                'max_websites' => 60,
                'max_databases' => 120,
                'max_mailboxes' => 250,
                'max_ftp_accounts' => 60,
                'max_disk_mb' => 153600,
                'is_reseller' => true,
                'max_accounts' => 25,
            ],
        );

        $reseller = $this->account('reseller@freenetly.test', 'Rita Reseller', UserRole::Reseller, plan: $resellerPlan);
        $reseller->forceFill([
            'max_accounts' => 5,
            'company_name' => 'Rita Hosting',
            'support_email' => 'help@rita.test',
            'brand_color' => '#0f766e',
            'panel_domain' => 'panel.rita.test',
            'ns1' => 'ns1.rita.test',
            'ns2' => 'ns2.rita.test',
        ])->save();

        foreach ([
            $this->account('liam@freenetly.test', 'Liam Ortega', plan: $starter),
            $this->account('zoe@freenetly.test', 'Zoe Nakamura', plan: $starter),
        ] as $client) {
            if ($client->parent_id === null) {
                $client->forceFill(['parent_id' => $reseller->id])->save();
            }
        }

        $websites = [
            ['domain' => 'freenetly.com', 'owner' => 'Maya Chen', 'user_id' => $maya->id, 'notes' => 'Marketing site with a Laravel backend.'],
            ['domain' => 'client-a.com', 'owner' => 'Owen Feld', 'user_id' => $owen->id, 'notes' => 'Legacy WordPress, keeps its .htaccess rules.'],
            ['domain' => 'store.example.com', 'owner' => 'Priya Raman', 'user_id' => $priya->id, 'notes' => 'WooCommerce store with permalinks.'],
            ['domain' => 'blog.example.org', 'owner' => 'Noah Beck', 'user_id' => $noah->id, 'notes' => 'Static blog with a small PHP comment API.'],
            ['domain' => 'staging.example.com', 'owner' => 'Maya Chen', 'user_id' => $maya->id, 'status' => ResourceStatus::Suspended, 'notes' => 'Paused after the last release.'],
        ];

        foreach ($websites as $index => $data) {
            Website::query()->create([
                'engine' => WebServerEngine::Hybrid,
                'document_root' => '/var/www/'.$data['domain'].'/public_html',
                'php_version' => '8.4',
                'port' => 80,
                'ssl_enabled' => true,
                'force_https' => true,
                'gzip_enabled' => true,
                'status' => ResourceStatus::Active,
                'created_at' => now()->subDays(20 - $index * 3),
                'updated_at' => now()->subDays(20 - $index * 3),
                ...$data,
            ]);
        }

        $databases = [
            ['name' => 'freenetly_core', 'engine' => DatabaseEngine::Mysql, 'username' => 'freenetly_app', 'size_mb' => 184, 'user_id' => $maya->id],
            ['name' => 'store_catalog', 'engine' => DatabaseEngine::Mariadb, 'username' => 'store_app', 'size_mb' => 962, 'user_id' => $priya->id],
            ['name' => 'client_a_wp', 'engine' => DatabaseEngine::Mysql, 'username' => 'clienta_wp', 'size_mb' => 312, 'user_id' => $owen->id],
            ['name' => 'blog_analytics', 'engine' => DatabaseEngine::Mariadb, 'username' => 'blog_stats', 'size_mb' => 47, 'user_id' => $noah->id],
        ];

        foreach ($databases as $index => $database) {
            DatabaseInstance::query()->create([
                'password' => Str::password(18, symbols: true),
                'charset' => 'utf8mb4',
                'status' => ResourceStatus::Active,
                'created_at' => now()->subDays(18 - $index * 2),
                'updated_at' => now()->subDays(18 - $index * 2),
                ...$database,
            ]);
        }

        $mailboxes = [
            ['email' => 'hello@freenetly.com', 'quota_mb' => 2048, 'user_id' => $maya->id],
            ['email' => 'billing@freenetly.com', 'quota_mb' => 1024, 'forward_to' => 'hello@freenetly.com', 'user_id' => $maya->id],
            ['email' => 'support@client-a.com', 'quota_mb' => 5120, 'user_id' => $owen->id],
            ['email' => 'orders@store.example.com', 'quota_mb' => 4096, 'user_id' => $priya->id],
            ['email' => 'noah@blog.example.org', 'quota_mb' => 512, 'user_id' => $noah->id],
        ];

        foreach ($mailboxes as $index => $mailbox) {
            MailAccount::query()->create([
                'domain' => Str::afterLast($mailbox['email'], '@'),
                'password' => Str::password(18, symbols: true),
                'forward_to' => null,
                'status' => ResourceStatus::Active,
                'created_at' => now()->subDays(16 - $index),
                'updated_at' => now()->subDays(16 - $index),
                ...$mailbox,
            ]);
        }

        $ftpAccounts = [
            ['username' => 'deploy_freenetly', 'home_directory' => '/var/www/freenetly.com/public_html', 'protocol' => FtpProtocol::Sftp, 'quota_mb' => 4096, 'user_id' => $maya->id],
            ['username' => 'client_a_files', 'home_directory' => '/var/www/client-a.com/public_html', 'protocol' => FtpProtocol::Ftps, 'quota_mb' => 2048, 'user_id' => $owen->id],
            ['username' => 'store_uploads', 'home_directory' => '/var/www/store.example.com/public_html/wp-content/uploads', 'protocol' => FtpProtocol::Sftp, 'quota_mb' => 8192, 'user_id' => $priya->id],
            ['username' => 'legacy_backup', 'home_directory' => '/var/www', 'protocol' => FtpProtocol::Ftp, 'quota_mb' => 1024, 'status' => ResourceStatus::Suspended, 'user_id' => $admin->id],
        ];

        foreach ($ftpAccounts as $index => $account) {
            FtpAccount::query()->create([
                'password' => Str::password(18, symbols: true),
                'status' => ResourceStatus::Active,
                'created_at' => now()->subDays(14 - $index * 2),
                'updated_at' => now()->subDays(14 - $index * 2),
                ...$account,
            ]);
        }
    }

    private function account(string $email, string $name, UserRole $role = UserRole::User, ?Plan $plan = null): User
    {
        return User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => 'password', 'role' => $role, 'plan_id' => $plan?->id],
        );
    }

    private function plan(
        string $name,
        string $notes,
        int $websites,
        int $databases,
        int $mailboxes,
        int $ftp,
        int $diskMb,
    ): Plan {
        return Plan::query()->firstOrCreate(
            ['name' => $name],
            [
                'notes' => $notes,
                'max_websites' => $websites,
                'max_databases' => $databases,
                'max_mailboxes' => $mailboxes,
                'max_ftp_accounts' => $ftp,
                'max_disk_mb' => $diskMb,
            ],
        );
    }
}
