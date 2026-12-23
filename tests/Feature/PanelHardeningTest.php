<?php

namespace Tests\Feature;

use App\Jobs\RunPanelTask;
use App\Models\CronJob;
use App\Models\HostingPackage;
use App\Models\ManagedDatabase;
use App\Models\PanelTask;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountLifecycle;
use App\Services\AccountUsage;
use App\Services\ApacheSites;
use App\Services\FtpAccounts;
use App\Services\ManagedDatabases;
use App\Services\PanelHelper;
use App\Services\ParkedDomains;
use App\Services\SiteFiles;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class PanelHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_operator_cannot_read_the_logs_of_another_site(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $other = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->actingAs($other)
            ->get(route('websites.logs', $site))
            ->assertForbidden();
    }

    public function test_an_operator_cannot_delete_another_account_database(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $other = User::factory()->create(['role' => 'operator']);
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $owner->id]);

        $jobs = Mockery::mock(ManagedDatabases::class);
        $jobs->shouldNotReceive('drop');
        $this->app->instance(ManagedDatabases::class, $jobs);

        $this->actingAs($other)
            ->delete(route('databases.destroy', $database))
            ->assertForbidden();

        $this->assertDatabaseHas('managed_databases', ['name' => 'shop']);
    }

    public function test_an_operator_sees_only_its_own_cron_jobs(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $other = User::factory()->create(['role' => 'operator']);

        CronJob::create(['user_id' => $owner->id, 'schedule' => '0 3 * * *', 'command' => 'my-command', 'enabled' => true]);
        CronJob::create(['user_id' => $other->id, 'schedule' => '0 4 * * *', 'command' => 'other-command', 'enabled' => true]);

        $this->actingAs($owner)
            ->get(route('cron.index'))
            ->assertOk()
            ->assertSee('my-command')
            ->assertDontSee('other-command');
    }

    public function test_an_operator_cannot_toggle_another_cron_job(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $other = User::factory()->create(['role' => 'operator']);
        $job = CronJob::create(['user_id' => $owner->id, 'schedule' => '0 3 * * *', 'command' => 'my-command', 'enabled' => true]);

        $this->actingAs($other)
            ->post(route('cron.toggle', $job))
            ->assertForbidden();
    }

    public function test_a_suspended_account_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'password' => 'secret-password',
            'suspended_at' => now(),
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'secret-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_suspended_session_is_ended(): void
    {
        $user = User::factory()->create(['role' => 'operator', 'suspended_at' => now()]);

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('login'));
    }

    public function test_an_admin_can_suspend_an_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create(['role' => 'operator', 'domain' => 'example.com']);

        $lifecycle = Mockery::mock(AccountLifecycle::class);
        $lifecycle->shouldReceive('suspend')->once()->withArgs(fn ($user) => $user->is($account));
        $this->app->instance(AccountLifecycle::class, $lifecycle);

        $this->actingAs($admin)
            ->post(route('accounts.suspend', $account))
            ->assertSessionHas('status');
    }

    public function test_suspend_uses_the_suspended_site_page(): void
    {
        $user = User::factory()->create(['role' => 'operator', 'domain' => 'example.com']);
        $this->site($user, 'example.com');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->with('site:suspend', 'example.com')->once();
        $this->app->instance(PanelHelper::class, $helper);

        app(AccountLifecycle::class)->suspend($user);

        $this->assertTrue($user->fresh()->isSuspended());
    }

    public function test_an_admin_can_terminate_an_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create(['role' => 'operator', 'domain' => 'example.com']);

        $lifecycle = Mockery::mock(AccountLifecycle::class);
        $lifecycle->shouldReceive('terminate')->once()->andReturn([]);
        $this->app->instance(AccountLifecycle::class, $lifecycle);

        $this->actingAs($admin)
            ->post(route('accounts.terminate', $account))
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('status');
    }

    public function test_a_short_password_is_refused(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('users.index'))
            ->post(route('users.store'), [
                'name' => 'New user',
                'email' => 'new@example.com',
                'password' => 'short1',
                'role' => 'operator',
            ])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_the_admin_ip_list_can_block_an_address(): void
    {
        config(['panel.admin_ips' => '10.9.9.9']);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('accounts.index'))
            ->assertForbidden();
    }

    public function test_the_ftp_limit_stops_an_extra_login(): void
    {
        $package = HostingPackage::default();
        $package->update(['ftp_accounts' => 0]);

        $user = User::factory()->create(['role' => 'operator', 'package_id' => $package->id, 'domain' => 'example.com']);
        $site = $this->site($user, 'example.com');

        $ftp = Mockery::mock(FtpAccounts::class);
        $ftp->shouldNotReceive('create');
        $this->app->instance(FtpAccounts::class, $ftp);

        $this->actingAs($user)
            ->from(route('ftp.index'))
            ->post(route('ftp.store'), ['website_id' => $site->id, 'username' => 'ftp_files'])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('ftp_accounts', 0);
    }

    public function test_the_parked_domain_limit_stops_an_extra_domain(): void
    {
        $package = HostingPackage::default();
        $package->update(['parked_domains' => 0]);

        $user = User::factory()->create(['role' => 'operator', 'package_id' => $package->id, 'domain' => 'example.com']);
        $site = $this->site($user, 'example.com');

        $parked = Mockery::mock(ParkedDomains::class);
        $parked->shouldNotReceive('park');
        $this->app->instance(ParkedDomains::class, $parked);

        $this->actingAs($user)
            ->from(route('parked.index'))
            ->post(route('parked.store'), ['website_id' => $site->id, 'domain' => 'second.com'])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('parked_domains', 0);
    }

    public function test_wordpress_install_is_queued(): void
    {
        Queue::fake();

        $package = HostingPackage::default();
        $user = User::factory()->create(['role' => 'operator', 'package_id' => $package->id, 'domain' => 'example.com']);
        $site = $this->site($user, 'example.com');

        $this->actingAs($user)
            ->post(route('wordpress.store'), [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('panel_tasks', ['type' => 'wordpress', 'status' => 'queued']);
        Queue::assertPushed(RunPanelTask::class);
    }

    public function test_the_queued_wordpress_job_creates_the_database(): void
    {
        $package = HostingPackage::default();
        $user = User::factory()->create(['role' => 'operator', 'package_id' => $package->id, 'domain' => 'example.com']);
        $site = $this->site($user, 'example.com');

        $task = PanelTask::create([
            'user_id' => $user->id,
            'type' => 'wordpress',
            'status' => 'queued',
            'payload' => [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
                'name' => 'wp_example_ab12',
                'admin_password' => 'WordPressPass1',
            ],
        ]);

        $databases = Mockery::mock(ManagedDatabases::class);
        $databases->shouldReceive('create')->once()->with('wp_example_ab12')->andReturn('db-password');
        $databases->shouldReceive('username')->andReturn('wp_example_ab12_u');
        $this->app->instance(ManagedDatabases::class, $databases);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runLong')->once()
            ->withArgs(fn (...$args) => $args[0] === 'wp:install' && $args[1] === 'example.com')
            ->andReturn('WordPress is installed.');
        $this->app->instance(PanelHelper::class, $helper);

        (new RunPanelTask($task->id))->handle($helper, $databases);

        $this->assertSame('ok', $task->fresh()->status);
        $this->assertDatabaseCount('managed_databases', 1);
    }

    public function test_phpmyadmin_signon_uses_the_own_database_for_an_operator(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $user->id]);

        $manager = Mockery::mock(ManagedDatabases::class);
        $manager->shouldReceive('phpMyAdminCredentials')
            ->once()
            ->with($user->id, ['shop'])
            ->andReturn(['username' => 'pma_'.$user->id, 'password' => 'GeneratedPass123']);
        $this->app->instance(ManagedDatabases::class, $manager);

        $previous = ini_get('session.save_path');
        ini_set('session.save_path', sys_get_temp_dir());
        $file = null;

        try {
            $response = $this->actingAs($user)->get(route('phpmyadmin.signon'));

            $response->assertRedirect(url('/phpmyadmin/index.php?server=2'));
            $response->assertCookie('SignonSession');

            $cookie = $response->getCookie('SignonSession', false);
            $this->assertNotNull($cookie);

            $file = rtrim(sys_get_temp_dir(), '/').'/sess_'.$cookie->getValue();
            $this->assertFileExists($file);
            $content = (string) file_get_contents($file);
            $this->assertStringContainsString('PMA_single_signon_user|'.serialize('pma_'.$user->id), $content);
            $this->assertStringContainsString('PMA_single_signon_password|'.serialize('GeneratedPass123'), $content);
        } finally {
            if ($file !== null) {
                @unlink($file);
            }

            if ($previous !== false) {
                ini_set('session.save_path', $previous);
            }
        }
    }

    public function test_phpmyadmin_signon_sends_an_operator_without_databases_to_the_databases_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('phpmyadmin.signon'))
            ->assertRedirect(route('databases.index'))
            ->assertSessionHas('error');
    }

    public function test_an_operator_cannot_open_the_panel_update_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('panel-update.index'))
            ->assertForbidden();
    }

    public function test_the_panel_update_page_shows_for_an_admin(): void
    {
        // The page asks the update source for the newest release.
        Http::fake();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('panel-update.index'))
            ->assertOk()
            ->assertSee('Update the panel')
            ->assertSee((string) config('panel.version'));
    }

    public function test_a_file_can_be_downloaded(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user, 'example.com');

        $files = Mockery::mock(SiteFiles::class);
        $files->shouldReceive('stream')->once()->with('example.com', 'public_html/a.txt')->andReturn(['hello']);
        $this->app->instance(SiteFiles::class, $files);

        $this->actingAs($user)
            ->get(route('files.download', ['website' => $site, 'path' => 'public_html/a.txt']))
            ->assertOk()
            ->assertHeader('Content-Disposition');
    }

    public function test_a_file_can_be_moved_to_a_folder(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user, 'example.com');

        $files = Mockery::mock(SiteFiles::class);
        $files->shouldReceive('rename')->once()
            ->with('example.com', 'public_html/a.txt', 'public_html/sub/a.txt');
        $this->app->instance(SiteFiles::class, $files);

        $this->actingAs($user)
            ->post(route('files.move', $site), ['path' => 'public_html/a.txt', 'folder' => 'public_html/sub'])
            ->assertSessionHas('status');
    }

    public function test_the_account_usage_reads_disk_and_bandwidth_from_the_helper(): void
    {
        $package = HostingPackage::default();
        $user = User::factory()->create(['role' => 'operator', 'package_id' => $package->id, 'domain' => 'example.com']);
        $this->site($user, 'example.com');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->with('site:disk-bytes', 'example.com')->andReturn('1024');
        $helper->shouldReceive('run')->with('site:bandwidth', 'example.com')->andReturn('2048');
        $this->app->instance(PanelHelper::class, $helper);

        $usage = app(AccountUsage::class);

        $this->assertSame(1024, $usage->diskUsedBytes($user));
        $this->assertSame(2048, $usage->bandwidthUsedBytes($user));
        $this->assertSame(1024 * 1024 * 1024, $usage->diskLimitBytes($user));
    }

    public function test_the_disk_limit_stops_an_upload(): void
    {
        $package = HostingPackage::default();
        $user = User::factory()->create(['role' => 'operator', 'package_id' => $package->id, 'domain' => 'example.com']);
        $site = $this->site($user, 'example.com');

        $usage = Mockery::mock(AccountUsage::class);
        $usage->shouldReceive('diskUsedBytes')->andReturn(1024 * 1024 * 1024);
        $this->app->instance(AccountUsage::class, $usage);

        $files = Mockery::mock(SiteFiles::class);
        $files->shouldNotReceive('write');
        $this->app->instance(SiteFiles::class, $files);

        $this->actingAs($user)
            ->from(route('files.browse', $site))
            ->post(route('files.upload', $site), [
                'path' => 'public_html',
                'file' => UploadedFile::fake()->create('big.txt', 10, 'text/plain'),
            ])
            ->assertSessionHas('error');
    }

    public function test_an_admin_can_create_a_reset_link(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create(['role' => 'operator', 'domain' => 'example.com']);

        $this->actingAs($admin)
            ->from(route('accounts.index'))
            ->post(route('accounts.reset-link', $account))
            ->assertSessionHas('status');
    }

    public function test_a_reset_link_is_sent(): void
    {
        Notification::fake();

        $user = User::factory()->create(['role' => 'operator']);

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_a_password_can_be_reset(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $token = Password::createToken($user);

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewSecret12345',
            'password_confirmation' => 'NewSecret12345',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewSecret12345', $user->fresh()->password));
    }

    public function test_a_site_can_be_copied_for_staging(): void
    {
        $user = User::factory()->create(['role' => 'operator', 'domain' => 'example.com']);
        $site = $this->site($user, 'example.com');

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->with('staging.example.com')->andReturnFalse();
        $sites->shouldReceive('create')->once()->with('staging.example.com', '8.3');
        $sites->shouldReceive('configurePhp')->once();
        $sites->shouldReceive('documentRoot')->with('staging.example.com')->andReturn('/var/www/staging.example.com/public_html');
        $this->app->instance(ApacheSites::class, $sites);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('site:clone', 'example.com', 'staging.example.com');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('websites.staging', $site), ['domain' => 'staging.example.com'])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('websites', ['domain' => 'staging.example.com', 'user_id' => $user->id]);
    }

    private function site(User $owner, string $domain): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => "/var/www/{$domain}/public_html",
            'user_id' => $owner->id,
        ]);
    }
}
