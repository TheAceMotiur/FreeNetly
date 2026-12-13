<?php

namespace Tests\Feature;

use App\Models\HostingPackage;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountUsage;
use App\Services\ApacheSites;
use App\Services\Firewall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class FirewallAndBandwidthTest extends TestCase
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

    public function test_an_operator_cannot_open_the_firewall_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('admin.firewall.index'))
            ->assertForbidden();
    }

    public function test_the_firewall_page_shows_rules_and_banned_addresses(): void
    {
        $firewall = Mockery::mock(Firewall::class);
        $firewall->shouldReceive('status')->andReturn([
            'ufw' => true,
            'active' => true,
            'rules' => [['port' => '80/tcp', 'action' => 'ALLOW', 'from' => 'Anywhere']],
        ]);
        $firewall->shouldReceive('fail2ban')->andReturn([
            'installed' => true,
            'jails' => [['name' => 'sshd', 'banned' => ['203.0.113.9']]],
        ]);
        $this->app->instance(Firewall::class, $firewall);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.firewall.index'))
            ->assertOk()
            ->assertSee('80/tcp')
            ->assertSee('203.0.113.9');
    }

    public function test_an_admin_can_open_a_port(): void
    {
        $firewall = Mockery::mock(Firewall::class);
        $firewall->shouldReceive('allow')->once()->with('8080/tcp');
        $this->app->instance(Firewall::class, $firewall);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.firewall.allow'), ['port' => '8080/tcp'])
            ->assertSessionHas('status');
    }

    public function test_a_bad_port_is_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('admin.firewall.index'))
            ->post(route('admin.firewall.allow'), ['port' => '80/tcp; rm -rf /'])
            ->assertSessionHasErrors('port');
    }

    public function test_php_settings_are_saved_and_sent_to_the_helper(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('changePhpSettings')->once()->with('example.com', 512, 300, 128, 10);
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->post(route('websites.php-settings.store', $site), [
                'php_memory_mb' => 512,
                'php_max_execution' => 300,
                'php_upload_mb' => 128,
                'php_max_children' => 10,
            ])
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('websites', [
            'id' => $site->id,
            'php_memory_mb' => 512,
            'php_max_children' => 10,
        ]);
    }

    public function test_php_settings_are_validated(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user);

        $this->actingAs($user)
            ->from(route('websites.php-settings', $site))
            ->post(route('websites.php-settings.store', $site), [
                'php_memory_mb' => 9000,
                'php_max_execution' => 120,
                'php_upload_mb' => 64,
                'php_max_children' => 8,
            ])
            ->assertSessionHasErrors('php_memory_mb');
    }

    public function test_the_bandwidth_command_blocks_a_site_at_the_limit(): void
    {
        $package = HostingPackage::default();
        $user = User::factory()->create(['role' => 'operator', 'package_id' => $package->id]);
        $site = $this->site($user);

        $usage = Mockery::mock(AccountUsage::class);
        $usage->shouldReceive('bandwidthUsedBytes')->andReturn($package->bandwidth_mb * 1024 * 1024);
        $this->app->instance(AccountUsage::class, $usage);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('limitBandwidth')->once()->with('example.com', true);
        $this->app->instance(ApacheSites::class, $sites);

        $this->artisan('panel:bandwidth')->assertSuccessful();

        $this->assertNotNull($site->fresh()->bandwidth_blocked_at);
    }

    public function test_the_bandwidth_command_opens_the_site_again_below_the_limit(): void
    {
        $package = HostingPackage::default();
        $user = User::factory()->create(['role' => 'operator', 'package_id' => $package->id]);
        $site = $this->site($user);
        $site->update(['bandwidth_blocked_at' => now()]);

        $usage = Mockery::mock(AccountUsage::class);
        $usage->shouldReceive('bandwidthUsedBytes')->andReturn(1024);
        $this->app->instance(AccountUsage::class, $usage);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('limitBandwidth')->once()->with('example.com', false);
        $this->app->instance(ApacheSites::class, $sites);

        $this->artisan('panel:bandwidth')->assertSuccessful();

        $this->assertNull($site->fresh()->bandwidth_blocked_at);
    }
}
