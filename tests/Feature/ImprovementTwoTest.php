<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\DnsZone;
use App\Models\HostingPackage;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\User;
use App\Models\Website;
use App\Services\BackupService;
use App\Services\DiskQuota;
use App\Services\DnsZones;
use App\Services\MailDelivery;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class ImprovementTwoTest extends TestCase
{
    use RefreshDatabase;

    private function site(User $user, string $domain = 'example.com'): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
        ]);
    }

    public function test_the_package_disk_limit_is_shared_by_the_sites(): void
    {
        $package = HostingPackage::default();
        $package->update(['disk_mb' => 1024]);

        $user = User::factory()->create(['role' => 'operator', 'package_id' => $package->id, 'domain' => 'example.com']);
        $this->site($user);
        $this->site($user, 'second.com');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('quota:apply', 'example.com', '512');
        $helper->shouldReceive('run')->once()->with('quota:apply', 'second.com', '512');
        $this->app->instance(PanelHelper::class, $helper);

        $applied = app(DiskQuota::class)->applyForAccount($user->fresh());

        $this->assertSame(2, $applied);
    }

    public function test_a_dkim_key_is_made_and_the_record_goes_to_the_zone(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user);
        Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => 'secret',
            'quota_mb' => 512,
        ]);
        DnsZone::create(['domain' => 'example.com', 'ip' => '10.0.0.1']);

        $mail = Mockery::mock(MailDelivery::class);
        $mail->shouldReceive('hasDomain')->once()->with('example.com')->andReturnTrue();
        $mail->shouldReceive('makeDkim')->once()->with('example.com')
            ->andReturn(['name' => 'mail._domainkey.example.com', 'txt' => 'v=DKIM1; k=rsa; p=ABC']);
        $this->app->instance(MailDelivery::class, $mail);

        $dns = Mockery::mock(DnsZones::class);
        $dns->shouldReceive('sync')->once();
        $this->app->instance(DnsZones::class, $dns);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.mail-delivery.dkim'), ['domain' => 'example.com'])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('dns_records', [
            'name' => 'mail._domainkey',
            'type' => 'TXT',
            'content' => 'v=DKIM1; k=rsa; p=ABC',
        ]);
    }

    public function test_the_mail_dns_records_include_the_mail_host_and_spf(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user);
        Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => 'secret',
            'quota_mb' => 512,
        ]);
        $zone = DnsZone::create(['domain' => 'example.com', 'ip' => '10.0.0.1']);
        $zone->records()->create([
            'name' => '@',
            'type' => 'TXT',
            'content' => 'google-site-verification=123',
            'ttl' => 3600,
        ]);

        $dns = Mockery::mock(DnsZones::class);
        $dns->shouldReceive('sync')->once();
        $this->app->instance(DnsZones::class, $dns);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.mail-delivery.dns'), ['domain' => 'example.com'])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('dns_records', ['name' => 'mail', 'type' => 'A', 'content' => '10.0.0.1']);
        $this->assertDatabaseHas('dns_records', ['name' => '@', 'type' => 'MX', 'content' => 'mail.example.com']);
        $this->assertDatabaseHas('dns_records', ['name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 a mx ~all']);
        $this->assertDatabaseHas('dns_records', ['name' => '_dmarc', 'type' => 'TXT', 'content' => 'v=DMARC1; p=none']);
    }

    public function test_a_domain_without_a_mailbox_is_refused(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.mail-delivery.dkim'), ['domain' => 'other.com'])
            ->assertNotFound();
    }

    public function test_mail_delivery_accepts_a_domain_with_only_an_alias(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user);

        MailAlias::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'alias' => '@example.com',
            'destination' => 'owner@example.net',
        ]);

        $this->assertTrue(app(MailDelivery::class)->hasDomain('example.com'));
        $this->assertFalse(app(MailDelivery::class)->hasDomain('other.com'));
    }

    public function test_one_database_can_be_restored(): void
    {
        $backup = Backup::create(['filename' => 'full-20261222-030000.tar.gz', 'kind' => 'full', 'size' => 10]);

        $backups = Mockery::mock(BackupService::class);
        $backups->shouldReceive('restoreDatabase')->once()->withArgs(fn ($row, $name) => $row->is($backup) && $name === 'shop');
        $this->app->instance(BackupService::class, $backups);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('admin.backups.preview', $backup))
            ->post(route('admin.backups.restore-db', $backup), ['database' => 'shop'])
            ->assertSessionHas('status');
    }

    public function test_one_path_can_be_restored(): void
    {
        $backup = Backup::create(['filename' => 'full-20261222-040000.tar.gz', 'kind' => 'full', 'size' => 10]);

        $backups = Mockery::mock(BackupService::class);
        $backups->shouldReceive('restorePath')->once()
            ->withArgs(fn ($row, $path) => $row->is($backup) && $path === 'example.com/public_html/index.php');
        $this->app->instance(BackupService::class, $backups);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('admin.backups.preview', $backup))
            ->post(route('admin.backups.restore-path', $backup), ['path' => 'example.com/public_html/index.php'])
            ->assertSessionHas('status');
    }

    public function test_a_path_outside_a_site_is_refused(): void
    {
        $backup = Backup::create(['filename' => 'full-20261222-050000.tar.gz', 'kind' => 'full', 'size' => 10]);

        $backups = Mockery::mock(BackupService::class);
        $backups->shouldNotReceive('restorePath');
        $this->app->instance(BackupService::class, $backups);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('admin.backups.preview', $backup))
            ->post(route('admin.backups.restore-path', $backup), ['path' => '../../etc/passwd'])
            ->assertSessionHasErrors('path');
    }

    public function test_the_alert_list_warns_when_no_offsite_copy_is_set(): void
    {
        config(['panel.offsite_command' => '']);
        Cache::flush();

        $this->artisan('panel:alerts', ['--no-mail' => true])->assertSuccessful();

        $alerts = Cache::get('panel.alerts');
        $text = implode(' ', array_column($alerts['items'], 'text'));

        $this->assertStringContainsString('No off-site backup copy is set', $text);
    }
}
