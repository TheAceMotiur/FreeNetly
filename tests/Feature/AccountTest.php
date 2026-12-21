<?php

namespace Tests\Feature;

use App\Models\HostingPackage;
use App\Models\ManagedDatabase;
use App\Models\User;
use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_default_package_has_one_gb_and_fifty_gb_limits(): void
    {
        $package = HostingPackage::default();

        $this->assertNotNull($package);
        $this->assertTrue($package->is_default);
        $this->assertSame(1024, $package->disk_mb);
        $this->assertSame(51200, $package->bandwidth_mb);
        $this->assertSame(3, $package->ftp_accounts);
        $this->assertSame(5, $package->mysql_databases);
        $this->assertSame(5, $package->addon_domains);
        $this->assertSame(6, $package->parked_domains);
        $this->assertSame(6, $package->maxWebsites());
    }

    public function test_an_admin_can_add_a_hosting_package(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/hosting-packages')
            ->assertOk()
            ->assertSee('Default package')
            ->assertSee('50 GB');

        $this->actingAs($admin)
            ->post('/hosting-packages', [
                'name' => 'Small',
                'disk_mb' => 2048,
                'bandwidth_mb' => 102400,
                'ftp_accounts' => 1,
                'mysql_databases' => 2,
                'addon_domains' => 3,
                'parked_domains' => 4,
                'mailboxes' => 5,
                'mail_aliases' => 5,
                'backups' => 5,
            ])
            ->assertRedirect('/hosting-packages');

        $this->assertDatabaseHas('hosting_packages', [
            'name' => 'Small',
            'disk_mb' => 2048,
            'mysql_databases' => 2,
            'addon_domains' => 3,
        ]);
    }

    public function test_an_admin_can_create_an_account_with_a_domain(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $package = HostingPackage::default();
        $this->mockSites();
        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->once()->andReturn('The zone is saved.');
        });

        $this->actingAs($admin)
            ->post('/accounts', [
                'domain' => 'example.com',
                'username' => 'example_user',
                'name' => 'Example',
                'email' => 'owner@example.com',
                'password' => 'secret-password1',
                'package_id' => $package->id,
            ])
            ->assertRedirect('/accounts')
            ->assertSessionHas('account_login');

        $account = User::where('email', 'owner@example.com')->firstOrFail();

        $this->assertSame('operator', $account->role);
        $this->assertSame('example.com', $account->domain);
        $this->assertSame('example_user', $account->username);
        $this->assertSame($package->id, $account->package_id);
        $this->assertDatabaseHas('websites', [
            'domain' => 'example.com',
            'user_id' => $account->id,
        ]);
        $this->assertDatabaseHas('dns_zones', ['domain' => 'example.com']);
    }

    public function test_an_admin_can_try_https_for_a_new_account(): void
    {
        config(['panel.acme_email' => 'owner@example.com', 'panel.dns_ip' => '']);

        $admin = User::factory()->create(['role' => 'admin']);
        $package = HostingPackage::default();

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->once()->with('example.com')->andReturnFalse();
        $sites->shouldReceive('create')->once()->with('example.com', '8.3');
        $sites->shouldReceive('documentRoot')->with('example.com')->andReturn('/var/www/example.com/public_html');
        $sites->shouldReceive('secure')->once()->with('example.com', 'owner@example.com');
        $this->app->instance(ApacheSites::class, $sites);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->once()->andReturn('The zone is saved.');
        });

        $this->actingAs($admin)
            ->post('/accounts', [
                'domain' => 'example.com',
                'username' => 'example_user',
                'name' => 'Example',
                'email' => 'owner@example.com',
                'password' => 'secret-password1',
                'package_id' => $package->id,
                'https' => '1',
            ])
            ->assertRedirect('/accounts')
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, 'HTTPS is on'));

        $this->assertDatabaseHas('websites', ['domain' => 'example.com', 'https' => true]);
    }

    public function test_an_operator_cannot_open_the_accounts_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get('/accounts')
            ->assertForbidden();
    }

    public function test_the_account_page_shows_the_package_limits(): void
    {
        $package = HostingPackage::default();
        $account = User::factory()->create([
            'role' => 'operator',
            'package_id' => $package->id,
            'domain' => 'example.com',
        ]);

        $this->actingAs($account)
            ->get('/account')
            ->assertOk()
            ->assertSee('Disk space')
            ->assertSee('Bandwidth per month')
            ->assertSee('FTP accounts')
            ->assertSee('Addon domains')
            ->assertSee('Mailboxes')
            ->assertSee('Mail aliases')
            ->assertSee('Default');
    }

    public function test_the_addon_domain_limit_stops_an_extra_website(): void
    {
        $package = HostingPackage::default();
        $account = User::factory()->create([
            'role' => 'operator',
            'package_id' => $package->id,
            'domain' => 'example.com',
        ]);

        for ($i = 1; $i <= 6; $i++) {
            Website::create([
                'domain' => "site{$i}.example.com",
                'document_root' => "/var/www/site{$i}.example.com/public_html",
                'user_id' => $account->id,
            ]);
        }

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->andReturnFalse();
        $sites->shouldNotReceive('create');
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($account)
            ->from('/websites')
            ->post('/websites', ['domain' => 'extra.example.com', 'php_version' => '8.3'])
            ->assertRedirect('/websites')
            ->assertSessionHas('error');

        $this->assertDatabaseCount('websites', 6);
    }

    public function test_the_mysql_limit_stops_an_extra_database(): void
    {
        $package = HostingPackage::create([
            'name' => 'No databases',
            'disk_mb' => 1024,
            'bandwidth_mb' => 51200,
            'ftp_accounts' => 0,
            'mysql_databases' => 0,
            'addon_domains' => 0,
            'parked_domains' => 0,
        ]);

        $account = User::factory()->create([
            'role' => 'operator',
            'package_id' => $package->id,
            'domain' => 'example.com',
        ]);

        $this->actingAs($account)
            ->from('/databases')
            ->post('/databases', ['name' => 'app_db'])
            ->assertRedirect('/databases')
            ->assertSessionHas('error');

        $this->assertDatabaseCount('managed_databases', 0);
    }

    public function test_an_account_sees_only_its_own_websites_and_databases(): void
    {
        $package = HostingPackage::default();
        $account = User::factory()->create([
            'role' => 'operator',
            'package_id' => $package->id,
            'domain' => 'mine.com',
        ]);
        $other = User::factory()->create(['role' => 'operator']);

        $mine = Website::create([
            'domain' => 'mine.com',
            'document_root' => '/var/www/mine.com/public_html',
            'user_id' => $account->id,
        ]);
        Website::create([
            'domain' => 'other.com',
            'document_root' => '/var/www/other.com/public_html',
            'user_id' => $other->id,
        ]);
        ManagedDatabase::create(['name' => 'mine_db', 'username' => 'mine_db_u', 'user_id' => $account->id]);
        ManagedDatabase::create(['name' => 'other_db', 'username' => 'other_db_u', 'user_id' => $other->id]);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('isEnabled')->andReturnTrue();
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($account)
            ->get('/websites')
            ->assertOk()
            ->assertSee('mine.com')
            ->assertDontSee('other.com');

        $this->actingAs($account)
            ->get('/databases')
            ->assertOk()
            ->assertSee('mine_db')
            ->assertDontSee('other_db');

        $this->assertSame($mine->id, $mine->id);
    }

    private function mockSites(): void
    {
        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->once()->with('example.com')->andReturnFalse();
        $sites->shouldReceive('create')->once()->with('example.com', '8.3');
        $sites->shouldReceive('documentRoot')->with('example.com')->andReturn('/var/www/example.com/public_html');
        $this->app->instance(ApacheSites::class, $sites);
    }
}
