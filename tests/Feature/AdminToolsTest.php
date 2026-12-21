<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Backup;
use App\Models\CronJob;
use App\Models\DnsZone;
use App\Models\HostingPackage;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\ManagedDatabase;
use App\Models\ParkedDomain;
use App\Models\User;
use App\Models\Website;
use App\Services\BackupService;
use App\Services\MailAccounts;
use App\Services\PanelHelper;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

/**
 * Package edit, mail limits, user edit, two factor reset, user restore,
 * cron edit, account search and activity filters.
 */
class AdminToolsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function limits(array $over = []): array
    {
        return $over + [
            'disk_mb' => 2048,
            'bandwidth_mb' => 102400,
            'ftp_accounts' => 3,
            'mysql_databases' => 5,
            'addon_domains' => 5,
            'parked_domains' => 5,
            'mailboxes' => 10,
            'mail_aliases' => 10,
            'backups' => 10,
        ];
    }

    private function site(User $user, string $domain = 'example.com'): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
        ]);
    }

    private function account(string $name, array $extra = []): User
    {
        return User::factory()->create($extra + [
            'role' => 'operator',
            'domain' => $name,
            'package_id' => HostingPackage::default()->id,
        ]);
    }

    public function test_an_admin_can_change_a_hosting_package(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $package = HostingPackage::create($this->limits(['name' => 'Small', 'mailboxes' => 4]));

        $this->actingAs($admin)
            ->post(route('hosting-packages.update', $package), $this->limits([
                'name' => 'Bigger',
                'disk_mb' => 4096,
                'mailboxes' => 8,
                'reseller_allowed' => '1',
            ]))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('hosting_packages', [
            'id' => $package->id,
            'name' => 'Bigger',
            'disk_mb' => 4096,
            'mailboxes' => 8,
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'package.hosting.update']);
    }

    public function test_a_package_change_below_the_use_of_an_account_is_refused(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $package = HostingPackage::create($this->limits(['name' => 'Room']));
        $account = $this->account('busy.test', ['package_id' => $package->id]);

        for ($i = 1; $i <= 3; $i++) {
            ManagedDatabase::create([
                'name' => 'app_'.$i,
                'username' => 'app_'.$i.'_u',
                'user_id' => $account->id,
            ]);
        }

        $this->actingAs($admin)
            ->from(route('hosting-packages.index'))
            ->post(route('hosting-packages.update', $package), $this->limits([
                'name' => 'Room',
                'mysql_databases' => 1,
            ]))
            ->assertSessionHas('error');

        $this->assertSame(5, $package->fresh()->mysql_databases);
    }

    public function test_a_package_in_use_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $package = HostingPackage::create($this->limits(['name' => 'Used']));
        $this->account('used.test', ['package_id' => $package->id]);

        $this->actingAs($admin)
            ->from(route('hosting-packages.index'))
            ->delete(route('hosting-packages.destroy', $package))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('hosting_packages', ['id' => $package->id]);
    }

    public function test_a_free_package_can_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $package = HostingPackage::create($this->limits(['name' => 'Free']));

        $this->actingAs($admin)
            ->delete(route('hosting-packages.destroy', $package))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('hosting_packages', ['id' => $package->id]);
        $this->assertNotNull(HostingPackage::default());
    }

    public function test_the_mailbox_limit_of_the_package_stops_a_new_mailbox(): void
    {
        $package = HostingPackage::create($this->limits(['name' => 'One box', 'mailboxes' => 1]));
        $user = $this->account('example.com', ['package_id' => $package->id]);
        $site = $this->site($user);

        Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'first@example.com',
            'password' => 'x',
            'quota_mb' => 256,
        ]);

        $this->actingAs($user)
            ->from(route('mail.index'))
            ->post(route('mail.store'), [
                'website_id' => $site->id,
                'local' => 'second',
                'password' => 'Mail-pass1234',
                'quota_mb' => 256,
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('mailboxes', 1);
    }

    public function test_the_alias_limit_of_the_package_stops_a_new_alias(): void
    {
        $package = HostingPackage::create($this->limits(['name' => 'One alias', 'mail_aliases' => 1]));
        $user = $this->account('example.com', ['package_id' => $package->id]);
        $site = $this->site($user);

        MailAlias::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'alias' => 'info@example.com',
            'destination' => 'you@example.net',
        ]);

        $this->actingAs($user)
            ->from(route('mail.index'))
            ->post(route('mail.aliases.store'), [
                'website_id' => $site->id,
                'local' => 'sales',
                'destination' => 'you@example.net',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('mail_aliases', 1);
    }

    public function test_an_admin_can_edit_a_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create([
            'role' => 'operator',
            'name' => 'Old Name',
            'email' => 'old@example.com',
        ]);

        $this->actingAs($admin)
            ->post(route('users.update', $target), [
                'name' => 'New Name',
                'email' => 'new@example.com',
                'role' => 'admin',
                'password' => 'NewSecret12345',
            ])
            ->assertSessionHas('status');

        $fresh = $target->fresh();

        $this->assertSame('New Name', $fresh->name);
        $this->assertSame('new@example.com', $fresh->email);
        $this->assertSame('admin', $fresh->role);
        $this->assertTrue(Hash::check('NewSecret12345', $fresh->password));
        $this->assertTrue($fresh->must_change_password);
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.update']);
    }

    public function test_an_admin_cannot_change_the_own_role(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email' => 'admin@example.com',
        ]);

        $this->actingAs($admin)
            ->from(route('users.index'))
            ->post(route('users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => 'operator',
            ])
            ->assertSessionHas('error');

        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_an_admin_can_clear_two_factor_for_a_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create([
            'role' => 'operator',
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('users.two-factor.reset', $target))
            ->assertSessionHas('status');

        $fresh = $target->fresh();

        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_confirmed_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.two_factor_reset']);
    }

    public function test_a_user_can_restore_an_own_site_backup(): void
    {
        $user = $this->account('example.com');
        $site = $this->site($user);

        $backup = Backup::create([
            'filename' => 'site-example.com-20261225-030000.tar.gz',
            'kind' => 'site',
            'website_id' => $site->id,
            'size' => 10,
        ]);

        $service = Mockery::mock(BackupService::class);
        $service->shouldReceive('restore')->once()->withArgs(fn ($row) => $row->is($backup));
        $this->app->instance(BackupService::class, $service);

        $this->actingAs($user)
            ->post(route('backups.restore', $backup))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('activity_logs', ['action' => 'backup.restore']);
    }

    public function test_a_user_cannot_restore_the_backup_of_another_account(): void
    {
        $owner = $this->account('owner.com');
        $other = $this->account('other.com');
        $backup = Backup::create([
            'filename' => 'site-owner.com-20261225-030000.tar.gz',
            'kind' => 'site',
            'website_id' => $this->site($owner, 'owner.com')->id,
            'size' => 10,
        ]);

        $this->actingAs($other)
            ->post(route('backups.restore', $backup))
            ->assertForbidden();
    }

    public function test_a_cron_job_can_be_changed(): void
    {
        $user = $this->account('example.com');
        $site = $this->site($user);
        $site->update(['system_user' => 'site_test']);
        $job = CronJob::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'schedule' => '0 3 * * *',
            'command' => 'php /var/www/example.com/old.php',
            'enabled' => true,
        ]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('cron:set', (string) $job->id, 'site_test', '0 4 * * *', 'php /var/www/example.com/new.php', '1')
            ->andReturn('');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('cron.update', $job), [
                'website_id' => $site->id,
                'schedule' => '0 4 * * *',
                'command' => 'php /var/www/example.com/new.php',
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('cron_jobs', [
            'id' => $job->id,
            'website_id' => $site->id,
            'schedule' => '0 4 * * *',
            'command' => 'php /var/www/example.com/new.php',
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'cron.update']);
    }

    public function test_an_account_must_pick_a_website_for_a_cron_job(): void
    {
        $user = $this->account('example.com');

        $this->actingAs($user)
            ->from(route('cron.index'))
            ->post(route('cron.store'), [
                'schedule' => '0 3 * * *',
                'command' => 'php /var/www/example.com/artisan schedule:run',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('cron_jobs', 0);
    }

    public function test_a_service_cannot_be_restarted_by_an_account(): void
    {
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('run');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($this->account('example.com'))
            ->post(route('services.restart'), ['name' => 'mariadb'])
            ->assertForbidden();
    }

    public function test_an_admin_can_restart_a_service(): void
    {
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('service:restart', 'mariadb')->andReturn('');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.services.restart'), ['name' => 'mariadb'])
            ->assertSessionHas('status');
    }

    public function test_an_admin_edit_with_a_short_password_changes_nothing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create([
            'role' => 'operator',
            'name' => 'Old Name',
            'email' => 'old@example.com',
        ]);

        $this->actingAs($admin)
            ->post(route('users.update', $target), [
                'name' => 'New Name',
                'email' => 'new@example.com',
                'role' => 'operator',
                'password' => 'short',
            ])
            ->assertSessionHasErrors('password');

        $fresh = $target->fresh();
        $this->assertSame('Old Name', $fresh->name);
        $this->assertSame('old@example.com', $fresh->email);
    }

    public function test_a_package_change_below_the_mailboxes_is_refused(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $package = HostingPackage::create($this->limits(['name' => 'Mail room']));
        $account = $this->account('example.com', ['package_id' => $package->id]);
        $site = $this->site($account);

        for ($i = 1; $i <= 3; $i++) {
            Mailbox::create([
                'website_id' => $site->id,
                'user_id' => $account->id,
                'email' => 'box'.$i.'@example.com',
                'password' => 'x',
                'quota_mb' => 256,
            ]);
        }

        $this->actingAs($admin)
            ->from(route('hosting-packages.index'))
            ->post(route('hosting-packages.update', $package), $this->limits([
                'name' => 'Mail room',
                'mailboxes' => 1,
            ]))
            ->assertSessionHas('error');

        $this->assertSame(10, $package->fresh()->mailboxes);
    }

    public function test_terminating_an_account_removes_mailboxes_and_sites_through_the_helper(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = $this->account('gone.test');
        $site = $this->site($account, 'gone.test');

        Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $account->id,
            'email' => 'info@gone.test',
            'password' => 'x',
            'quota_mb' => 256,
        ]);

        $dir = sys_get_temp_dir().'/freenetly-site-backup-'.uniqid();
        mkdir($dir);
        config(['panel.backup_dir' => $dir]);
        $filename = 'site-gone.test-20261231-120000.tar.gz';
        file_put_contents($dir.'/'.$filename, 'archive');
        Backup::create([
            'filename' => $filename,
            'kind' => 'site',
            'website_id' => $site->id,
            'size' => 7,
        ]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('mail:delete', 'info@gone.test')->andReturn('');
        $helper->shouldReceive('run')->once()->with('site:delete', 'gone.test', 'delete')->andReturn('');
        $helper->shouldReceive('runInput')->once()->with(Mockery::type('string'), 'dav:access')->andReturn('ok');
        $this->app->instance(PanelHelper::class, $helper);

        try {
            $this->actingAs($admin)
                ->post(route('accounts.terminate', $account), ['delete_files' => '1'])
                ->assertRedirect(route('accounts.index'))
                ->assertSessionHas('status');

            $this->assertDatabaseMissing('users', ['id' => $account->id]);
            $this->assertDatabaseMissing('websites', ['id' => $site->id]);
            $this->assertDatabaseMissing('mailboxes', ['email' => 'info@gone.test']);
            $this->assertDatabaseMissing('backups', ['filename' => $filename]);
            $this->assertFileDoesNotExist($dir.'/'.$filename);
        } finally {
            @unlink($dir.'/'.$filename);
            @rmdir($dir);
        }
    }

    public function test_terminating_an_account_removes_its_dns_zone(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = $this->account('gone.test');
        $this->site($account, 'gone.test');
        DnsZone::create(['domain' => 'gone.test', 'ip' => '203.0.113.10']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('site:delete', 'gone.test', 'archive')->andReturn('');
        $helper->shouldReceive('run')->once()->with('dns:zone:delete', 'gone.test')->andReturn('');
        $helper->shouldReceive('runInput')->once()->with(Mockery::type('string'), 'dav:access')->andReturn('ok');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($admin)
            ->post(route('accounts.terminate', $account))
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('dns_zones', ['domain' => 'gone.test']);
    }

    public function test_the_panel_users_page_does_not_list_hosting_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->account('hosting.test');

        $this->actingAs($admin)
            ->get('/users')
            ->assertOk()
            ->assertDontSee('hosting.test');
    }

    public function test_a_hosting_account_cannot_be_changed_from_the_panel_users_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = $this->account('hosting.test');

        $this->actingAs($admin)
            ->post(route('users.update', $account), [
                'name' => 'Changed',
                'email' => 'changed@example.com',
                'role' => 'admin',
            ])
            ->assertNotFound();

        $fresh = $account->fresh();
        $this->assertSame('operator', $fresh->role);
        $this->assertSame('hosting.test', $fresh->domain);
    }

    public function test_a_dns_zone_of_a_parked_domain_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = $this->account('owner.test');
        $site = $this->site($owner, 'owner.test');

        ParkedDomain::create([
            'user_id' => $owner->id,
            'website_id' => $site->id,
            'domain' => 'parked.test',
        ]);
        $zone = DnsZone::create(['domain' => 'parked.test', 'ip' => '203.0.113.10']);

        $this->actingAs($admin)
            ->from(route('admin.dns.index'))
            ->delete(route('admin.dns.destroy', $zone))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('dns_zones', ['id' => $zone->id]);
    }

    public function test_the_accounts_page_searches_by_text(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->account('alpha.test');
        $this->account('beta.test');

        $this->actingAs($admin)
            ->get('/accounts?q=beta')
            ->assertOk()
            ->assertSee('beta.test')
            ->assertDontSee('alpha.test');
    }

    public function test_the_activity_log_filters_by_action_text(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        ActivityLog::create(['action' => 'site.create', 'description' => 'Created alpha.test']);
        ActivityLog::create(['action' => 'mail.create', 'description' => 'Created info@beta.test']);

        $this->actingAs($admin)
            ->get('/activity?action=mail.create')
            ->assertOk()
            ->assertSee('mail.create')
            ->assertDontSee('site.create');
    }

    public function test_the_activity_log_filters_by_date(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        ActivityLog::create(['action' => 'site.create', 'description' => 'Created alpha.test'])
            ->forceFill(['created_at' => now()->subDays(40)])->save();
        ActivityLog::create(['action' => 'site.create', 'description' => 'Created beta.test']);

        $this->actingAs($admin)
            ->get('/activity?from='.now()->subDays(10)->toDateString())
            ->assertOk()
            ->assertSee('beta.test')
            ->assertDontSee('alpha.test');
    }

    public function test_the_last_default_package_stays_default(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $package = HostingPackage::default();

        $this->actingAs($admin)
            ->from(route('hosting-packages.index'))
            ->post(route('hosting-packages.update', $package), $this->limits([
                'name' => $package->name,
            ]))
            ->assertSessionHas('error');

        $this->assertTrue($package->fresh()->is_default);
    }

    public function test_a_mailbox_that_an_admin_adds_belongs_to_the_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $package = HostingPackage::create($this->limits(['name' => 'Box', 'mailboxes' => 2]));
        $user = $this->account('example.com', ['package_id' => $package->id]);
        $site = $this->site($user);

        $mail = Mockery::mock(MailAccounts::class);
        $mail->shouldReceive('create')->once()
            ->withArgs(fn ($owner, $website, $local) => $owner->is($user) && $website->is($site) && $local === 'info')
            ->andReturnUsing(fn () => Mailbox::create([
                'website_id' => $site->id,
                'user_id' => $user->id,
                'email' => 'info@example.com',
                'password' => '$6$test',
                'quota_mb' => 256,
            ]));
        $this->app->instance(MailAccounts::class, $mail);

        $this->actingAs($admin)
            ->post(route('admin.mail.store'), [
                'website_id' => $site->id,
                'local' => 'info',
                'password' => 'Mail-pass1234',
                'quota_mb' => 256,
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('mailboxes', ['email' => 'info@example.com', 'user_id' => $user->id]);
    }

    public function test_the_prune_command_removes_only_old_rows(): void
    {
        ActivityLog::create(['action' => 'site.create', 'description' => 'Created old.test'])
            ->forceFill(['created_at' => now()->subDays(120)])->save();
        ActivityLog::create(['action' => 'site.create', 'description' => 'Created new.test']);

        $this->artisan('panel:activity-prune --days=90')->assertSuccessful();

        $this->assertDatabaseMissing('activity_logs', ['description' => 'Created old.test']);
        $this->assertDatabaseHas('activity_logs', ['description' => 'Created new.test']);
    }
}
