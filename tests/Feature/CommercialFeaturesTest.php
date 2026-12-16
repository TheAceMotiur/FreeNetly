<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Backup;
use App\Models\BackupRemoteTarget;
use App\Models\DnsZone;
use App\Models\HostingPackage;
use App\Models\Mailbox;
use App\Models\MailFilterRule;
use App\Models\ManagedDatabase;
use App\Models\PanelSetting;
use App\Models\UsageSnapshot;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountLifecycle;
use App\Services\AccountUsage;
use App\Services\BackupService;
use App\Services\MailDelivery;
use App\Services\ManagedDatabases;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Mockery;
use Tests\TestCase;

class CommercialFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function account(string $domain = 'example.com', array $over = []): User
    {
        return User::factory()->create($over + [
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

    /**
     * @return array{0: User, 1: array<string, string>}
     */
    private function token(array $over = []): array
    {
        $user = $this->account('example.com', $over);
        [, $plain] = ApiToken::issue($user, 'scripts');

        return [$user, ['Authorization' => 'Bearer '.$plain]];
    }

    public function test_caa_srv_records_and_zone_import_export_work(): void
    {
        $admin = $this->admin();
        $zone = DnsZone::create(['domain' => 'example.com', 'ip' => '203.0.113.10', 'serial' => 1]);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->andReturn('The zone is saved.');
        });

        $this->actingAs($admin)
            ->post(route('admin.dns.records.store', $zone), [
                'name' => '@',
                'type' => 'CAA',
                'content' => '0 issue "letsencrypt.org"',
                'ttl' => 3600,
            ])
            ->assertSessionHas('status');

        $this->actingAs($admin)
            ->post(route('admin.dns.records.store', $zone), [
                'name' => '_sip._tcp',
                'type' => 'SRV',
                'content' => '5 5060 sip.example.com',
                'priority' => 10,
                'ttl' => 3600,
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('dns_records', ['type' => 'CAA', 'content' => '0 issue "letsencrypt.org"']);
        $this->assertDatabaseHas('dns_records', ['type' => 'SRV', 'content' => '5 5060 sip.example.com', 'priority' => 10]);

        $export = $this->actingAs($admin)->get(route('admin.dns.export', $zone));
        $export->assertOk();
        $this->assertStringContainsString('CAA 0 issue "letsencrypt.org"', $export->getContent());
        $this->assertStringContainsString('SRV 10 5 5060 sip.example.com.', $export->getContent());

        $this->actingAs($admin)
            ->post(route('admin.dns.import', $zone), [
                'text' => "www 3600 IN A 203.0.113.10\n@ 3600 IN TXT \"hello world\"\n_sip._tcp 3600 IN SRV 10 5 5060 sip.example.com\n",
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('dns_records', ['name' => 'www', 'type' => 'A', 'content' => '203.0.113.10']);
        $this->assertDatabaseHas('dns_records', ['type' => 'TXT', 'content' => 'hello world']);

        // A customer may add a CAA record but not an NS record.
        $user = $this->account('user.example');
        $this->site($user, 'user.example');
        $userZone = DnsZone::create(['domain' => 'user.example', 'ip' => '203.0.113.10', 'serial' => 2]);

        $this->actingAs($user)
            ->post(route('dns.records.store', $userZone), [
                'name' => '@',
                'type' => 'CAA',
                'content' => '128 issue "ca.example.net"',
            ])
            ->assertSessionHas('status');

        $this->actingAs($user)
            ->post(route('dns.records.store', $userZone), [
                'name' => '@',
                'type' => 'NS',
                'content' => 'ns1.example.net',
            ])
            ->assertSessionHasErrors('type');
    }

    public function test_mail_protection_rules_autoresponder_and_webmail_work(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $mailbox = Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => 'x',
            'quota_mb' => 256,
            'active' => true,
        ]);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->andReturn('Saved.');
            $mock->shouldReceive('runLong')->andReturn("http://mail.example.com/webmail\nRoundcube is ready.");
            $mock->shouldReceive('run')->andReturn('');
        });

        $this->actingAs($user)
            ->post(route('mail.protection', $site), [
                'enabled' => '1',
                'spam_score' => 7,
                'virus_filter' => '1',
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('mail_protections', [
            'website_id' => $site->id,
            'enabled' => true,
            'spam_score' => 7,
            'virus_filter' => true,
        ]);

        $this->actingAs($user)
            ->post(route('mail.protection.rules.store', $site), [
                'kind' => 'block',
                'value' => 'spam@example.com',
            ])
            ->assertSessionHas('status');

        $rule = MailFilterRule::where('value', 'spam@example.com')->firstOrFail();

        $this->actingAs($user)
            ->delete(route('mail.protection.rules.destroy', $rule))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('mail_filter_rules', ['id' => $rule->id]);

        $this->actingAs($user)
            ->post(route('mail.autoresponder', $mailbox), [
                'enabled' => '1',
                'subject' => 'Away',
                'body' => 'I am away until Monday.',
                'until' => now()->addWeek()->toDateString(),
            ])
            ->assertSessionHas('status');

        $mailbox->refresh();
        $this->assertTrue($mailbox->autoresponder_enabled);
        $this->assertSame('Away', $mailbox->autoresponder_subject);

        $this->actingAs($user)
            ->post(route('mail.autoresponder', $mailbox), [
                'subject' => 'Away',
                'body' => 'I am away.',
            ])
            ->assertSessionHas('status');

        $this->assertFalse($mailbox->refresh()->autoresponder_enabled);

        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.mail-delivery.webmail.install'), ['host' => 'mail.example.com'])
            ->assertSessionHas('status');

        $this->assertSame('http://mail.example.com/webmail', PanelSetting::get('webmail_url'));
    }

    public function test_mail_test_reports_the_checks(): void
    {
        $admin = $this->admin();

        $delivery = Mockery::mock(MailDelivery::class);
        $delivery->shouldReceive('test')->once()->with('example.com')->andReturn([
            ['name' => 'MX record', 'ok' => true, 'found' => 'mail.example.com', 'hint' => ''],
        ]);
        $this->app->instance(MailDelivery::class, $delivery);

        $this->actingAs($admin)
            ->post(route('admin.mail-delivery.test'), ['domain' => 'example.com'])
            ->assertSessionHas('mail_test');

        $this->assertSame('example.com', session('mail_test')['domain']);
        $this->assertCount(1, session('mail_test')['results']);
    }

    public function test_a_site_can_be_scanned_and_its_attack_filter_switched(): void
    {
        $user = $this->account();
        $site = $this->site($user);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runLong')
                ->with('site:scan', 'example.com')
                ->once()
                ->andReturn("scanned=12\nthreats=1\nthreat=/var/www/example.com/public_html/bad.php");
            $mock->shouldReceive('run')->andReturn('The web attack filter is on.');
        });

        $this->actingAs($user)
            ->post(route('websites.scan', $site))
            ->assertSessionHas('error');

        $site->refresh();
        $this->assertFalse($site->last_scan_ok);
        $this->assertStringContainsString('bad.php', (string) $site->last_scan_result);
        $this->assertNotNull($site->last_scan_at);

        $this->actingAs($user)
            ->post(route('websites.waf', $site))
            ->assertSessionHas('status');

        $this->assertTrue($site->refresh()->waf_enabled);

        $this->actingAs($user)
            ->post(route('websites.waf', $site))
            ->assertSessionHas('status');

        $this->assertFalse($site->refresh()->waf_enabled);
    }

    public function test_the_usage_command_stores_a_row_and_the_account_shows_history(): void
    {
        $user = $this->account();
        $this->site($user);

        $usage = Mockery::mock(AccountUsage::class);
        $usage->shouldReceive('diskUsedBytes')->andReturn(2 * 1024 * 1024);
        $usage->shouldReceive('bandwidthUsedBytes')->andReturn(3 * 1024 * 1024);
        $usage->shouldReceive('summary')->andReturn([
            'disk' => ['label' => 'Disk space', 'used' => '2 MB', 'limit' => '1 GB', 'percent' => 1],
        ]);
        $this->app->instance(AccountUsage::class, $usage);

        $this->assertSame(0, Artisan::call('panel:usage-snapshot'));

        $this->assertDatabaseHas('usage_snapshots', [
            'user_id' => $user->id,
            'disk_mb' => 2,
            'bandwidth_mb' => 3,
        ]);

        $this->assertSame(1, UsageSnapshot::where('user_id', $user->id)->count());

        $this->actingAs($user)
            ->get(route('account.show'))
            ->assertOk()
            ->assertSee('Usage history (last 30 days)')
            ->assertSee(now()->toDateString());
    }

    public function test_bulk_account_actions_work_for_admin_and_reseller(): void
    {
        $admin = $this->admin();
        $one = $this->account('one.example');
        $two = $this->account('two.example');

        $this->actingAs($admin)
            ->post(route('accounts.bulk'), [
                'action' => 'suspend',
                'ids' => [$one->id, $two->id],
            ])
            ->assertSessionHas('status');

        $this->assertNotNull($one->refresh()->suspended_at);
        $this->assertNotNull($two->refresh()->suspended_at);

        $this->actingAs($admin)
            ->post(route('accounts.bulk'), [
                'action' => 'resume',
                'ids' => [$one->id, $two->id],
            ])
            ->assertSessionHas('status');

        $this->assertNull($one->refresh()->suspended_at);
        $this->assertNull($two->refresh()->suspended_at);

        $reseller = $this->account('reseller.example', [
            'is_reseller' => true,
            'reseller_max_accounts' => 3,
            'reseller_disk_mb' => 10240,
            'reseller_bandwidth_mb' => 102400,
        ]);
        $subOne = $this->account('sub1.example', ['reseller_id' => $reseller->id]);
        $subTwo = $this->account('sub2.example', ['reseller_id' => $reseller->id]);

        $this->actingAs($reseller)
            ->post(route('reseller.accounts.bulk'), [
                'action' => 'suspend',
                'ids' => [$subOne->id, $subTwo->id],
            ])
            ->assertSessionHas('status');

        $this->assertNotNull($subOne->refresh()->suspended_at);
        $this->assertNotNull($subTwo->refresh()->suspended_at);
    }

    public function test_the_offsite_target_is_saved_and_removed(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.backups.remote'), [
                'driver' => 's3',
                'bucket' => 'my-backups',
                'region' => 'eu-west-1',
                'endpoint' => '',
                'access_key' => 'AKIA123',
                'secret_key' => 'very-secret-key',
                'path' => 'freenetly/backups',
                'enabled' => '1',
            ])
            ->assertSessionHas('status');

        $target = BackupRemoteTarget::current();
        $this->assertNotNull($target);
        $this->assertSame('my-backups', $target->bucket);
        $this->assertSame('very-secret-key', $target->secret_key);
        $this->assertNotSame('very-secret-key', $target->getRawOriginal('secret_key'));

        $this->actingAs($admin)
            ->delete(route('admin.backups.remote.delete', $target))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('backup_remote_targets', 0);
    }

    public function test_api_expands_dns_databases_accounts_and_backups(): void
    {
        [$user, $headers] = $this->token();
        $site = $this->site($user);
        $zone = DnsZone::create(['domain' => 'example.com', 'ip' => '203.0.113.10', 'serial' => 1]);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->andReturn('The zone is saved.');
        });

        $created = $this->withHeaders($headers)
            ->postJson('/api/v1/dns-zones/'.$zone->id.'/records', [
                'name' => 'api',
                'type' => 'TXT',
                'content' => 'hello',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'api');

        $recordId = $created->json('data.id');

        $this->withHeaders($headers)
            ->getJson('/api/v1/dns-zones/'.$zone->id.'/records')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'api');

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/dns-zones/'.$zone->id.'/records/'.$recordId)
            ->assertOk();

        $this->assertDatabaseMissing('dns_records', ['id' => $recordId]);

        $databases = Mockery::mock(ManagedDatabases::class);
        $databases->shouldReceive('create')->once()->with('appdb')->andReturn('db-secret-1');
        $databases->shouldReceive('username')->once()->with('appdb')->andReturn('appdb_u');
        $databases->shouldReceive('drop')->once()->with('appdb', 'appdb_u');
        $databases->shouldReceive('dropPhpMyAdminCredentials')->once();
        $this->app->instance(ManagedDatabases::class, $databases);

        $this->withHeaders($headers)
            ->postJson('/api/v1/databases', ['name' => 'appdb'])
            ->assertStatus(201)
            ->assertJsonPath('data.username', 'appdb_u')
            ->assertJsonPath('data.password', 'db-secret-1');

        $this->withHeaders($headers)
            ->getJson('/api/v1/databases')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'appdb');

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/databases/'.ManagedDatabase::firstOrFail()->id)
            ->assertOk();

        $admin = $this->admin();
        [, $adminPlain] = ApiToken::issue($admin, 'admin');
        $adminHeaders = ['Authorization' => 'Bearer '.$adminPlain];
        $account = $this->account('other.example');

        $lifecycle = Mockery::mock(AccountLifecycle::class);
        $lifecycle->shouldReceive('suspend')->once();
        $lifecycle->shouldReceive('resume')->once();
        $this->app->instance(AccountLifecycle::class, $lifecycle);

        $this->withHeaders($adminHeaders)
            ->getJson('/api/v1/accounts')
            ->assertOk();

        $this->withHeaders($adminHeaders)
            ->postJson('/api/v1/accounts/'.$account->id.'/suspend')
            ->assertOk();

        $this->withHeaders($adminHeaders)
            ->postJson('/api/v1/accounts/'.$account->id.'/resume')
            ->assertOk();

        $backup = Backup::create([
            'filename' => 'freenetly-2026-12-27-000000.tar.gz',
            'kind' => 'full',
            'size' => 100,
            'has_system' => true,
        ]);

        $backups = Mockery::mock(BackupService::class);
        $backups->shouldReceive('copyOffsite')->once();
        $this->app->instance(BackupService::class, $backups);

        $this->withHeaders($adminHeaders)
            ->getJson('/api/v1/backups')
            ->assertOk()
            ->assertJsonPath('data.0.filename', $backup->filename);

        $this->withHeaders($adminHeaders)
            ->postJson('/api/v1/backups/'.$backup->id.'/offsite')
            ->assertOk();
    }
}
