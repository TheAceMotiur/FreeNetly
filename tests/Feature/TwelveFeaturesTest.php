<?php

namespace Tests\Feature;

use App\Models\AccountAlert;
use App\Models\ApiToken;
use App\Models\BackupSchedule;
use App\Models\CronJob;
use App\Models\DatabaseBackup;
use App\Models\DnsRecord;
use App\Models\DnsZone;
use App\Models\HostingPackage;
use App\Models\Mailbox;
use App\Models\ManagedDatabase;
use App\Models\Subdomain;
use App\Models\User;
use App\Models\UserRecoveryCode;
use App\Models\Website;
use App\Services\AccountLifecycle;
use App\Services\AccountUsage;
use App\Services\BackupService;
use App\Services\OwnerAlerts;
use App\Services\PanelHelper;
use App\Services\RecoveryCodes;
use App\Services\SiteCertificates;
use App\Services\SiteFiles;
use App\Services\StorageUsage;
use App\Services\Totp;
use App\Services\WebmailInstaller;
use App\Services\WebmailLogin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Mockery;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TwelveFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $domain = 'example.com'): User
    {
        return User::factory()->create([
            'role' => 'operator',
            'domain' => $domain,
            'package_id' => HostingPackage::default()->id,
        ]);
    }

    private function site(User $user, string $domain = 'example.com'): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
        ]);
    }

    public function test_suspending_an_account_stops_its_mail_and_resume_turns_it_on(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $mailbox = Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => 'secret',
            'quota_mb' => 512,
            'webmail_password' => 'secret',
        ]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('site:suspend', 'example.com')->andReturn('');
        $helper->shouldReceive('run')->once()->with('site:resume', 'example.com')->andReturn('');
        $this->app->instance(PanelHelper::class, $helper);

        $lifecycle = app(AccountLifecycle::class);
        $lifecycle->suspend($user);
        $this->assertTrue($mailbox->fresh()->suspended);

        $installer = Mockery::mock(WebmailInstaller::class);
        $installer->shouldReceive('url')->andReturn('https://mail.example.com');
        $login = new WebmailLogin($helper, $installer);
        $this->assertNull($login->link($mailbox->fresh()));

        $lifecycle->resume($user);
        $this->assertFalse($mailbox->fresh()->suspended);
    }

    public function test_a_password_change_ends_other_sessions_and_changes_the_remember_token(): void
    {
        $user = User::factory()->create(['role' => 'operator', 'password' => 'OldPassword12345']);
        $user->forceFill(['remember_token' => 'old-token'])->save();

        $response = $this->actingAs($user)->post(route('password.change.store'), [
            'current_password' => 'OldPassword12345',
            'password' => 'NewPassword12345',
            'password_confirmation' => 'NewPassword12345',
        ]);

        $response->assertRedirect(route('dashboard'));
        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('NewPassword12345', $fresh->password));
        $this->assertNotSame('old-token', $fresh->remember_token);
        $this->get('/')->assertOk();
    }

    public function test_an_old_session_password_hash_is_logged_out(): void
    {
        $user = User::factory()->create(['role' => 'operator', 'password' => 'NewPassword12345']);

        $this->actingAs($user)
            ->withSession(['password_hash_web' => 'an-old-hash'])
            ->get('/')
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_recovery_codes_work_once_and_new_codes_replace_old_ones(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $codes = RecoveryCodes::regenerate($user);

        $this->assertCount(10, $codes);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $codes[0]);
        $this->assertSame(10, RecoveryCodes::remaining($user));
        $this->assertTrue(RecoveryCodes::consume($user, $codes[0]));
        $this->assertFalse(RecoveryCodes::consume($user, $codes[0]));
        $this->assertSame(9, RecoveryCodes::remaining($user));

        $new = RecoveryCodes::regenerate($user);
        $this->assertSame(10, RecoveryCodes::remaining($user));
        $this->assertFalse(RecoveryCodes::consume($user, $codes[1]));
        $this->assertTrue(RecoveryCodes::consume($user, $new[0]));
    }

    public function test_a_recovery_code_signs_in_at_the_two_factor_challenge(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);
        $codes = RecoveryCodes::regenerate($user);

        $this->withSession(['two_factor_id' => $user->id, 'two_factor_remember' => false])
            ->post(route('two-factor.store'), ['code' => $codes[0]])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(9, RecoveryCodes::remaining($user));
        $this->assertSame(1, UserRecoveryCode::where('user_id', $user->id)->whereNotNull('used_at')->count());
    }

    public function test_the_security_page_shows_recovery_codes_once(): void
    {
        $user = User::factory()->create(['role' => 'operator', 'password' => 'Password12345']);

        $this->actingAs($user)
            ->withSession(['recovery_codes' => ['ABCD-EFGH']])
            ->get(route('security.index'))
            ->assertOk()
            ->assertSee('ABCD-EFGH')
            ->assertSee('Recovery codes');
    }

    public function test_a_read_only_api_token_cannot_write(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        [, $read] = ApiToken::issue($user, 'reader', 'read');
        [, $write] = ApiToken::issue($user, 'writer');

        $this->withHeader('Authorization', 'Bearer '.$read)->getJson('/api/v1/sites')->assertOk();
        $this->withHeader('Authorization', 'Bearer '.$read)
            ->postJson('/api/v1/sites', [])
            ->assertForbidden();

        $this->withHeader('Authorization', 'Bearer '.$write)
            ->postJson('/api/v1/sites', [])
            ->assertStatus(422);
    }

    public function test_an_admin_can_impersonate_an_account_and_return(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = $this->account('client.test');

        $this->actingAs($admin)
            ->post(route('accounts.impersonate', $target))
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($target);
        $this->assertSame($admin->id, session('impersonate_id'));

        $this->get('/')
            ->assertOk()
            ->assertSee('You are signed in as')
            ->assertSee($target->loginName())
            ->assertSee('Leave and return to admin');

        $this->post(route('impersonate.leave'))
            ->assertRedirect(route('accounts.index'));

        $this->assertAuthenticatedAs($admin);
        $this->assertNull(session('impersonate_id'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'account.impersonate']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'account.impersonate.leave']);
    }

    public function test_impersonation_refuses_a_suspended_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create(['role' => 'operator', 'suspended_at' => now()]);

        $this->actingAs($admin)
            ->post(route('accounts.impersonate', $target))
            ->assertForbidden();
    }

    public function test_the_owner_sees_usage_alerts_on_the_dashboard(): void
    {
        $user = $this->account();

        $usage = Mockery::mock(AccountUsage::class);
        $row = fn (string $label, int $percent = 10): array => [
            'label' => $label, 'used' => '1', 'limit' => '10', 'percent' => $percent,
        ];
        $usage->shouldReceive('summary')->andReturn([
            'disk' => ['label' => 'Disk space', 'used' => '950 MB', 'limit' => '1 GB', 'percent' => 95],
            'bandwidth' => ['label' => 'Bandwidth per month', 'used' => '1 GB', 'limit' => '10 GB', 'percent' => 10],
            'ftp' => $row('FTP accounts'),
            'mysql' => $row('MySQL databases'),
            'addon' => $row('Addon domains'),
            'parked' => $row('Parked domains'),
            'mailboxes' => $row('Mailboxes'),
            'aliases' => $row('Mail aliases'),
        ]);
        $this->app->instance(AccountUsage::class, $usage);

        $storage = Mockery::mock(StorageUsage::class);
        $storage->shouldReceive('mailboxBytes')->andReturn(0);
        $this->app->instance(StorageUsage::class, $storage);

        $certs = Mockery::mock(SiteCertificates::class);
        $certs->shouldReceive('list')->andReturn([]);
        $this->app->instance(SiteCertificates::class, $certs);

        app(OwnerAlerts::class)->refresh(false);

        $this->assertDatabaseHas('account_alerts', ['user_id' => $user->id, 'key' => 'disk', 'level' => 'warn']);
        $this->assertDatabaseMissing('account_alerts', ['user_id' => $user->id, 'key' => 'bandwidth']);

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('Your alerts')
            ->assertSee('Disk space is at 95%');
    }

    public function test_a_failed_site_backup_creates_an_owner_alert(): void
    {
        $user = $this->account();
        $site = $this->site($user);

        $backups = Mockery::mock(BackupService::class);
        $backups->shouldReceive('accountLimitError')->once()->andReturnNull();
        $backups->shouldReceive('createSite')->once()->andThrow(new RuntimeException('Disk is full.'));
        $this->app->instance(BackupService::class, $backups);

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->post(route('websites.backup', $site))
            ->assertSessionHas('error');

        $alert = AccountAlert::where('user_id', $user->id)->where('key', 'backup_failed')->first();
        $this->assertNotNull($alert);
        $this->assertStringContainsString('Disk is full.', $alert->text);
    }

    public function test_the_hosting_owner_can_copy_a_database_backup_off_site(): void
    {
        $user = $this->account();
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $user->id]);
        $backup = DatabaseBackup::create([
            'managed_database_id' => $database->id,
            'filename' => 'db-shop-20260101-000000.sql',
            'size' => 10,
        ]);

        config(['panel.offsite_command' => 'true {file}']);

        $this->actingAs($user)
            ->from(route('databases.index'))
            ->post(route('databases.backup.offsite', $backup))
            ->assertSessionHas('status');

        $this->assertNotNull($backup->fresh()->offsite_at);
    }

    public function test_old_database_backups_follow_the_backup_keep_days(): void
    {
        $user = $this->account();
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $user->id]);
        $old = DatabaseBackup::create([
            'managed_database_id' => $database->id,
            'filename' => 'db-shop-old.sql',
            'size' => 10,
        ]);
        $old->forceFill(['created_at' => now()->subDays(30)])->save();
        $new = DatabaseBackup::create([
            'managed_database_id' => $database->id,
            'filename' => 'db-shop-new.sql',
            'size' => 10,
        ]);

        BackupSchedule::current()->update(['keep_days' => 14]);

        $removed = app(BackupService::class)->prune();

        $this->assertSame(1, $removed);
        $this->assertDatabaseMissing('database_backups', ['id' => $old->id]);
        $this->assertDatabaseHas('database_backups', ['id' => $new->id]);
    }

    public function test_a_subdomain_can_get_https(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $subdomain = Subdomain::create([
            'user_id' => $user->id,
            'website_id' => $site->id,
            'prefix' => 'blog',
            'domain' => 'blog.example.com',
            'root' => 'blog',
        ]);

        config(['panel.acme_email' => 'owner@example.com']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('subdomain:secure', 'blog.example.com', 'example.com', 'blog', 'owner@example.com')
            ->andReturn('HTTPS is on for blog.example.com.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('subdomains.secure', $subdomain))
            ->assertRedirect(route('subdomains.index'));

        $this->assertTrue($subdomain->fresh()->https);
    }

    public function test_a_cron_job_can_run_now_and_keeps_its_output(): void
    {
        $user = $this->account();
        $job = CronJob::create([
            'website_id' => null,
            'user_id' => $user->id,
            'schedule' => '0 3 * * *',
            'command' => 'echo hi',
            'enabled' => true,
        ]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('cron:run', (string) $job->id, 'www-data', 'echo hi')
            ->andReturn("exit=0\nhello world");
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->from(route('cron.index'))
            ->post(route('cron.run', $job))
            ->assertSessionHas('status');

        $job->refresh();
        $this->assertSame(0, $job->last_exit_code);
        $this->assertSame('hello world', $job->last_output);
        $this->assertNotNull($job->last_run_at);
    }

    public function test_a_site_can_be_deployed_from_git_and_the_key_is_shown(): void
    {
        $user = $this->account();
        $site = $this->site($user);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('git:key', 'example.com')
            ->andReturn('ssh-ed25519 AAAAC3Nza test@example');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('git.key', $site))
            ->assertRedirect(route('git.index'))
            ->assertSessionHas('deploy_key');

        $helper->shouldReceive('run')->once()
            ->with('git:pull', 'example.com', 'git@github.com:owner/repo.git', 'main', 'public_html')
            ->andReturn("abc1234\n");
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('git.deploy', $site), [
                'git_repo' => 'git@github.com:owner/repo.git',
                'git_branch' => 'main',
                'git_folder' => 'public_html',
            ])
            ->assertRedirect(route('git.index'));

        $site->refresh();
        $this->assertSame('git@github.com:owner/repo.git', $site->git_repo);
        $this->assertSame('main', $site->git_branch);
        $this->assertSame('public_html', $site->git_folder);
        $this->assertSame('abc1234', $site->git_commit);
        $this->assertNotNull($site->git_deployed_at);
    }

    public function test_a_file_download_streams_in_parts(): void
    {
        $process = new Process(['sh', '-c', 'printf hello; printf world']);
        $process->start();

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('startRaw')->once()->with('file:download', 'example.com', 'public_html/a.txt')
            ->andReturn($process);

        $chunks = (new SiteFiles($helper))->stream('example.com', 'public_html/a.txt');
        $this->assertSame('helloworld', implode('', iterator_to_array($chunks, false)));
    }

    public function test_the_setup_check_page_lists_the_site_checks(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        config(['panel.dns_ip' => '203.0.113.10']);

        $zone = DnsZone::create(['domain' => 'example.com', 'ip' => '203.0.113.10']);
        DnsRecord::create(['dns_zone_id' => $zone->id, 'name' => '@', 'type' => 'MX', 'content' => 'mail.example.com', 'ttl' => 3600, 'priority' => 10]);
        DnsRecord::create(['dns_zone_id' => $zone->id, 'name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 a mx ~all', 'ttl' => 3600]);
        DnsRecord::create(['dns_zone_id' => $zone->id, 'name' => '_dmarc', 'type' => 'TXT', 'content' => 'v=DMARC1; p=none', 'ttl' => 3600]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('site:check', 'example.com')
            ->andReturn(json_encode([
                'dns' => ['203.0.113.10'],
                'http_code' => '200',
                'https' => true,
                'https_code' => '200',
                'cert_days' => 30,
                'files' => true,
                'index' => true,
            ]));
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->get(route('websites.check', $site))
            ->assertOk()
            ->assertSee('Setup check for example.com')
            ->assertSee('The A record points to 203.0.113.10.')
            ->assertSee('The site answers on HTTP with code 200.')
            ->assertSee('HTTPS works and the certificate has 30 days left.')
            ->assertSee('MX record')
            ->assertSee('SPF record')
            ->assertSee('DMARC record');
    }
}
