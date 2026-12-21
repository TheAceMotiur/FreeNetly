<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Backup;
use App\Models\DavShare;
use App\Models\DnsZone;
use App\Models\HostingPackage;
use App\Models\Mailbox;
use App\Models\MailDomain;
use App\Models\MailFilter;
use App\Models\MailFilterRule;
use App\Models\MailingList;
use App\Models\MailProtection;
use App\Models\ManagedDatabase;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountLifecycle;
use App\Services\ApacheSites;
use App\Services\BackupService;
use App\Services\DiskQuota;
use App\Services\ManagedDatabases;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Backup limits, account removal cleanup, calendar sharing, the admin two
 * factor notice, DNS record conflicts and the webmail one-time token.
 */
class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $domain = 'example.com', ?int $packageId = null): User
    {
        return User::factory()->create([
            'role' => 'operator',
            'domain' => $domain,
            'package_id' => $packageId ?? HostingPackage::default()->id,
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

    private function mailbox(User $user, Website $site, string $local = 'info'): Mailbox
    {
        return Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => $local.'@'.$site->domain,
            'password' => 'x',
            'webmail_password' => 'Mail-pass-123456',
            'dav_password' => 'Calendar-pass-1',
            'quota_mb' => 256,
            'active' => true,
        ]);
    }

    public function test_a_package_backup_limit_stops_an_extra_site_backup(): void
    {
        $package = HostingPackage::default();
        $package->update(['backups' => 1]);
        $user = $this->account('example.com', $package->id);
        $site = $this->site($user);

        $dir = sys_get_temp_dir().'/freenetly-limit-'.uniqid();
        mkdir($dir);
        config(['panel.backup_dir' => $dir]);

        Backup::create([
            'filename' => 'site-example.com-20260101-000000.tar.gz',
            'kind' => 'site',
            'website_id' => $site->id,
            'size' => 1,
        ]);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldNotReceive('run');
        });

        $this->actingAs($user)
            ->from(route('backups.index'))
            ->post(route('backups.store'), ['website_id' => $site->id])
            ->assertSessionHas('error');

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->post(route('websites.backup', $site))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('backups', 1);

        @rmdir($dir);
    }

    public function test_the_backup_prune_removes_backups_above_the_package_limit(): void
    {
        $package = HostingPackage::default();
        $package->update(['backups' => 1]);
        $user = $this->account('example.com', $package->id);
        $site = $this->site($user);

        $dir = sys_get_temp_dir().'/freenetly-prune-'.uniqid();
        mkdir($dir);
        config(['panel.backup_dir' => $dir]);

        $old = Backup::create([
            'filename' => 'site-example.com-20260101-000000.tar.gz',
            'kind' => 'site',
            'website_id' => $site->id,
            'size' => 1,
        ]);
        $old->forceFill(['created_at' => now()->subDay()])->save();

        $new = Backup::create([
            'filename' => 'site-example.com-20260102-000000.tar.gz',
            'kind' => 'site',
            'website_id' => $site->id,
            'size' => 1,
        ]);

        $removed = app(BackupService::class)->prune();

        $this->assertGreaterThanOrEqual(1, $removed);
        $this->assertDatabaseMissing('backups', ['id' => $old->id]);
        $this->assertDatabaseHas('backups', ['id' => $new->id]);

        @rmdir($dir);
    }

    public function test_terminating_an_account_removes_all_email_tool_rows_and_rebuilds_calendar_rights(): void
    {
        $account = $this->account('gone.test');
        $site = $this->site($account, 'gone.test');
        $mailbox = $this->mailbox($account, $site);

        MailFilter::create([
            'user_id' => $account->id,
            'mailbox_id' => $mailbox->id,
            'field' => 'from',
            'operator' => 'contains',
            'value' => 'spam',
            'action' => 'discard',
        ]);

        MailDomain::create([
            'website_id' => $site->id,
            'user_id' => $account->id,
            'domain' => 'gone.test',
            'routing' => 'local',
        ]);

        MailFilterRule::create([
            'website_id' => $site->id,
            'user_id' => $account->id,
            'kind' => 'spam',
            'value' => 'example.net',
        ]);

        MailProtection::create([
            'website_id' => $site->id,
            'enabled' => true,
            'spam_score' => 5,
            'virus_filter' => true,
        ]);

        $list = MailingList::create([
            'website_id' => $site->id,
            'user_id' => $account->id,
            'address' => 'news@gone.test',
            'active' => true,
        ]);
        $list->members()->create(['member' => 'member@example.net']);

        DavShare::create([
            'user_id' => $account->id,
            'owner_email' => 'info@gone.test',
            'collection' => 'calendar',
            'grantee' => 'boss@other.test',
            'access' => 'read',
        ]);
        DavShare::create([
            'user_id' => null,
            'owner_email' => 'boss@other.test',
            'collection' => 'calendar',
            'grantee' => 'info@gone.test',
            'access' => 'read',
        ]);
        $keep = DavShare::create([
            'user_id' => null,
            'owner_email' => 'someone@other.test',
            'collection' => 'calendar',
            'grantee' => 'boss@other.test',
            'access' => 'read',
        ]);

        $captured = null;

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('mail:delete', 'info@gone.test')->andReturn('');
        $helper->shouldReceive('run')->once()->with('site:delete', 'gone.test', 'archive')->andReturn('');
        $helper->shouldReceive('runInput')->once()->andReturnUsing(function (string $input, string ...$args) use (&$captured) {
            $captured = [$input, $args];

            return 'ok';
        });
        $this->app->instance(PanelHelper::class, $helper);

        $problems = app(AccountLifecycle::class)->terminate($account);

        $this->assertSame([], $problems);
        $this->assertDatabaseMissing('users', ['id' => $account->id]);
        $this->assertDatabaseCount('mail_filters', 0);
        $this->assertDatabaseCount('mail_domains', 0);
        $this->assertDatabaseCount('mail_filter_rules', 0);
        $this->assertDatabaseCount('mail_protections', 0);
        $this->assertDatabaseCount('mail_lists', 0);
        $this->assertDatabaseCount('mail_list_members', 0);
        $this->assertDatabaseHas('dav_shares', ['id' => $keep->id]);
        $this->assertDatabaseCount('dav_shares', 1);

        $this->assertNotNull($captured);
        $this->assertSame('dav:access', $captured[1][0]);
        $this->assertStringNotContainsString('info@gone.test', $captured[0]);
    }

    public function test_an_account_cannot_share_a_calendar_with_a_mailbox_of_another_account(): void
    {
        $owner = $this->account('owner.test');
        $ownerSite = $this->site($owner, 'owner.test');
        $this->mailbox($owner, $ownerSite, 'info');

        $other = $this->account('other.test');
        $otherSite = $this->site($other, 'other.test');
        $this->mailbox($other, $otherSite, 'boss');

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldNotReceive('runInput');
        });

        $this->actingAs($owner)
            ->from(route('mail.calendars-sharing'))
            ->post(route('mail.calendars-sharing.store'), [
                'owner_email' => 'info@owner.test',
                'collection' => 'calendar',
                'grantee' => 'boss@other.test',
                'access' => 'read',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('dav_shares', 0);

        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->once()->with(Mockery::type('string'), 'dav:access')->andReturn('ok');
        });

        $this->actingAs($admin)
            ->post(route('admin.mail.calendars-sharing.store'), [
                'owner_email' => 'info@owner.test',
                'collection' => 'calendar',
                'grantee' => 'boss@other.test',
                'access' => 'read',
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('dav_shares', [
            'owner_email' => 'info@owner.test',
            'grantee' => 'boss@other.test',
        ]);
    }

    public function test_an_admin_without_two_factor_sees_a_warning_on_the_server_home(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Two factor login is off for this admin account.');

        $admin->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('Two factor login is off for this admin account.');
    }

    public function test_dns_records_block_a_cname_next_to_other_records(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $zone = DnsZone::create(['domain' => 'example.com', 'ip' => '203.0.113.10']);
        $zone->records()->create(['name' => 'www', 'type' => 'A', 'content' => '203.0.113.10', 'ttl' => 3600]);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->once()->with(Mockery::type('string'), 'dns:zone:sync', 'example.com')->andReturn('ok');
        });

        $this->actingAs($user)
            ->from(route('dns.index'))
            ->post(route('dns.records.store', $zone), [
                'name' => 'www',
                'type' => 'CNAME',
                'content' => 'target.example.com',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('dns_records', ['name' => 'www', 'type' => 'CNAME']);

        $this->actingAs($user)
            ->post(route('dns.records.store', $zone), [
                'name' => 'sales',
                'type' => 'CNAME',
                'content' => 'target.example.com',
            ])
            ->assertSessionHas('status');

        $this->actingAs($user)
            ->from(route('dns.index'))
            ->post(route('dns.records.store', $zone), [
                'name' => 'sales',
                'type' => 'A',
                'content' => '203.0.113.20',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseHas('dns_records', ['name' => 'sales', 'type' => 'CNAME']);
        $this->assertDatabaseMissing('dns_records', ['name' => 'sales', 'type' => 'A']);
        $this->assertNotNull($site);
    }

    public function test_a_second_a_record_gives_a_warning(): void
    {
        $user = $this->account();
        $this->site($user);
        $zone = DnsZone::create(['domain' => 'example.com', 'ip' => '203.0.113.10']);
        $zone->records()->create(['name' => 'www', 'type' => 'A', 'content' => '203.0.113.10', 'ttl' => 3600]);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->once()->andReturn('ok');
        });

        $this->actingAs($user)
            ->post(route('dns.records.store', $zone), [
                'name' => 'www',
                'type' => 'A',
                'content' => '203.0.113.20',
            ])
            ->assertSessionHas('status', 'The record www A is added to example.com. Note: www now has 2 A records. Browsers use one of the addresses.');

        $this->assertDatabaseCount('dns_records', 2);
    }

    public function test_the_api_blocks_a_cname_next_to_other_records(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $zone = DnsZone::create(['domain' => 'example.com', 'ip' => '203.0.113.10']);
        $zone->records()->create(['name' => 'www', 'type' => 'A', 'content' => '203.0.113.10', 'ttl' => 3600]);
        [, $plain] = ApiToken::issue($user, 'scripts');

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldNotReceive('runInput');
        });

        $this->withHeader('Authorization', 'Bearer '.$plain)
            ->postJson('/api/v1/dns-zones/'.$zone->id.'/records', [
                'name' => 'www',
                'type' => 'CNAME',
                'content' => 'target.example.com',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'A CNAME record needs the name www for itself. Remove the other records with this name first.');

        $this->assertDatabaseMissing('dns_records', ['name' => 'www', 'type' => 'CNAME']);
        $this->assertNotNull($site);
    }

    public function test_a_staging_copy_is_removed_with_its_database_and_the_live_site_stays(): void
    {
        $user = $this->account();
        $source = $this->site($user);
        $copy = Website::create([
            'domain' => 'staging.example.com',
            'document_root' => '/var/www/staging.example.com/public_html',
            'user_id' => $user->id,
            'staging_source_id' => $source->id,
            'staging_database' => 'stg_example_ab12',
        ]);
        ManagedDatabase::create([
            'name' => 'stg_example_ab12',
            'username' => 'stg_example_ab12_u',
            'user_id' => $user->id,
        ]);

        $other = $this->account('other.test');

        $this->actingAs($other)
            ->post(route('websites.staging.remove', $copy))
            ->assertForbidden();

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->post(route('websites.staging.remove', $source))
            ->assertSessionHas('error');

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('delete')->once()->with('staging.example.com', false);
        $this->app->instance(ApacheSites::class, $sites);

        $databases = Mockery::mock(ManagedDatabases::class);
        $databases->shouldReceive('drop')->once()->with('stg_example_ab12', 'stg_example_ab12_u');
        $this->app->instance(ManagedDatabases::class, $databases);

        $this->actingAs($user)
            ->post(route('websites.staging.remove', $copy))
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('websites', ['id' => $copy->id]);
        $this->assertDatabaseMissing('managed_databases', ['name' => 'stg_example_ab12']);
        $this->assertDatabaseHas('websites', ['id' => $source->id]);
    }

    public function test_old_staging_copies_are_removed_by_the_daily_job(): void
    {
        $user = $this->account();
        $source = $this->site($user);
        $old = Website::create([
            'domain' => 'old.example.com',
            'document_root' => '/var/www/old.example.com/public_html',
            'user_id' => $user->id,
            'staging_source_id' => $source->id,
        ]);
        $old->forceFill(['created_at' => now()->subDays(20)])->save();

        $fresh = Website::create([
            'domain' => 'new.example.com',
            'document_root' => '/var/www/new.example.com/public_html',
            'user_id' => $user->id,
            'staging_source_id' => $source->id,
        ]);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('delete')->once()->with('old.example.com', false);
        $this->app->instance(ApacheSites::class, $sites);

        $databases = Mockery::mock(ManagedDatabases::class);
        $databases->shouldNotReceive('drop');
        $this->app->instance(ManagedDatabases::class, $databases);

        $this->artisan('panel:staging-prune')->assertSuccessful();

        $this->assertDatabaseMissing('websites', ['id' => $old->id]);
        $this->assertDatabaseHas('websites', ['id' => $fresh->id]);
    }

    public function test_the_server_home_warns_when_disk_quota_is_off(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $quota = Mockery::mock(DiskQuota::class);
        $quota->shouldReceive('status')->twice()->andReturn(
            ['active' => false, 'mounted' => true, 'tools' => true, 'fstype' => 'ext4'],
            ['active' => true, 'mounted' => true, 'tools' => true, 'fstype' => 'ext4'],
        );
        $this->app->instance(DiskQuota::class, $quota);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Disk quota is off.');

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('Disk quota is off.');
    }

    public function test_the_helper_saves_and_removes_webmail_one_time_tokens(): void
    {
        $helper = (string) file_get_contents(base_path('deploy/freenetly-helper'));

        $this->assertStringContainsString('webmail:token)', $helper);
        $this->assertStringContainsString('/etc/freenetly/webmail-tokens', $helper);
        $this->assertStringContainsString('@unlink($file)', $helper);
        $this->assertStringNotContainsString('hash_hmac(\'sha256\', $payload, $key)', $helper);
    }
}
