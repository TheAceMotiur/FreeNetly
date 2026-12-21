<?php

namespace Tests\Feature;

use App\Models\DnsZone;
use App\Models\HostingPackage;
use App\Models\ParkedDomain;
use App\Models\Subdomain;
use App\Models\User;
use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class DomainToolsTest extends TestCase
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

    private function zone(string $domain = 'example.com'): DnsZone
    {
        return DnsZone::create(['domain' => $domain, 'ip' => '203.0.113.10']);
    }

    private function noApache(): void
    {
        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->andReturnFalse();
        $this->app->instance(ApacheSites::class, $sites);
    }

    public function test_the_dashboard_lists_all_domain_tools(): void
    {
        $this->actingAs($this->account())
            ->get('/')
            ->assertOk()
            ->assertSeeInOrder([
                'Manage Domains',
                'Add Domain',
                'Add Addon Domain',
                'Subdomains',
                'Aliases',
                'Redirects',
                'DNS Zone Settings',
                'Network Tools',
                'Manage DNSSEC',
            ]);
    }

    public function test_manage_domains_lists_every_kind_of_domain_of_the_account(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $this->site($user, 'shop.example.com');
        ParkedDomain::create([
            'user_id' => $user->id,
            'website_id' => $site->id,
            'domain' => 'alias.test',
        ]);
        Subdomain::create([
            'user_id' => $user->id,
            'website_id' => $site->id,
            'prefix' => 'blog',
            'domain' => 'blog.example.com',
            'root' => 'blog',
        ]);
        $this->zone();

        $other = $this->account('other.test');
        $this->site($other, 'other.test');

        $this->actingAs($user)
            ->get(route('domains.index'))
            ->assertOk()
            ->assertSee('Manage Domains')
            ->assertSee('example.com')
            ->assertSee('shop.example.com')
            ->assertSee('alias.test')
            ->assertSee('blog.example.com')
            ->assertSee('Main domain')
            ->assertSee('Addon domain')
            ->assertSee('Alias')
            ->assertSee('Subdomain')
            ->assertDontSee('other.test');
    }

    public function test_the_two_add_domain_pages_render(): void
    {
        $user = $this->account();

        $this->actingAs($user)
            ->get(route('domains.add'))
            ->assertOk()
            ->assertSee('Add a domain')
            ->assertSee(route('websites.store'), false);

        $this->actingAs($user)
            ->get(route('domains.addon'))
            ->assertOk()
            ->assertSee('Add an addon domain')
            ->assertSee('addon slot');
    }

    public function test_the_aliases_page_uses_the_parked_domain_feature(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        ParkedDomain::create([
            'user_id' => $user->id,
            'website_id' => $site->id,
            'domain' => 'alias.test',
        ]);

        $this->actingAs($user)
            ->get(route('aliases.index'))
            ->assertOk()
            ->assertSee('Aliases')
            ->assertSee('alias.test')
            ->assertSee('Shows the site');
    }

    public function test_a_subdomain_creates_an_apache_site_and_a_dns_record(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $zone = $this->zone();
        $this->noApache();

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('subdomain:add', 'blog.example.com', 'example.com', 'blog')
            ->andReturn('The subdomain blog.example.com is ready.');
        $helper->shouldReceive('runInput')->once()
            ->withArgs(fn (string $input, string $action, string $domain): bool => $action === 'dns:zone:sync' && $domain === 'example.com')
            ->andReturn('The zone example.com is saved.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('subdomains.store'), ['website_id' => $site->id, 'prefix' => 'Blog'])
            ->assertRedirect(route('subdomains.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('subdomains', [
            'user_id' => $user->id,
            'website_id' => $site->id,
            'prefix' => 'blog',
            'domain' => 'blog.example.com',
            'root' => 'blog',
        ]);
        $this->assertDatabaseHas('dns_records', [
            'dns_zone_id' => $zone->id,
            'name' => 'blog',
            'type' => 'A',
            'content' => '203.0.113.10',
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'subdomain.create']);
    }

    public function test_a_new_subdomain_tries_https_when_the_box_is_ticked(): void
    {
        config(['panel.acme_email' => 'owner@example.com', 'panel.dns_ip' => '']);

        $user = $this->account();
        $site = $this->site($user);
        $this->zone();
        $this->noApache();

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('subdomain:add', 'blog.example.com', 'example.com', 'blog')
            ->andReturn('The subdomain blog.example.com is ready.');
        $helper->shouldReceive('run')->once()
            ->with('subdomain:secure', 'blog.example.com', 'example.com', 'blog', 'owner@example.com')
            ->andReturn('HTTPS is on for blog.example.com.');
        $helper->shouldReceive('runInput')->once()
            ->withArgs(fn (string $input, string $action): bool => $action === 'dns:zone:sync')
            ->andReturn('The zone example.com is saved.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('subdomains.store'), ['website_id' => $site->id, 'prefix' => 'blog', 'https' => '1'])
            ->assertRedirect(route('subdomains.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('subdomains', ['domain' => 'blog.example.com', 'https' => true]);
    }

    public function test_a_subdomain_is_removed_and_its_dns_record_is_cleared(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $zone = $this->zone();
        $record = $zone->records()->create([
            'name' => 'blog',
            'type' => 'A',
            'content' => '203.0.113.10',
            'ttl' => 3600,
        ]);
        $subdomain = Subdomain::create([
            'user_id' => $user->id,
            'website_id' => $site->id,
            'prefix' => 'blog',
            'domain' => 'blog.example.com',
            'root' => 'blog',
            'dns_record_id' => $record->id,
        ]);
        $this->noApache();

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('subdomain:remove', 'blog.example.com')
            ->andReturn('The subdomain blog.example.com is removed.');
        $helper->shouldReceive('runInput')->once()
            ->withArgs(fn (string $input, string $action): bool => $action === 'dns:zone:sync')
            ->andReturn('The zone example.com is saved.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->delete(route('subdomains.destroy', $subdomain))
            ->assertRedirect(route('subdomains.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('subdomains', ['id' => $subdomain->id]);
        $this->assertDatabaseMissing('dns_records', ['id' => $record->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'subdomain.delete']);
    }

    public function test_a_bad_or_reserved_subdomain_name_is_refused(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('run');
        $helper->shouldNotReceive('runInput');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->from(route('subdomains.index'))
            ->post(route('subdomains.store'), ['website_id' => $site->id, 'prefix' => 'bad name'])
            ->assertSessionHasErrors('prefix');

        $this->actingAs($user)
            ->from(route('subdomains.index'))
            ->post(route('subdomains.store'), ['website_id' => $site->id, 'prefix' => 'www'])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('subdomains', 0);
    }

    public function test_an_account_cannot_add_a_subdomain_to_another_site(): void
    {
        $owner = $this->account('owner.test');
        $site = $this->site($owner, 'owner.test');
        $intruder = $this->account('intruder.test');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('run');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($intruder)
            ->post(route('subdomains.store'), ['website_id' => $site->id, 'prefix' => 'blog'])
            ->assertForbidden();

        $this->assertDatabaseCount('subdomains', 0);
    }

    public function test_a_failed_subdomain_creation_rolls_back_the_apache_site(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $this->zone();
        $this->noApache();

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('subdomain:add', 'blog.example.com', 'example.com', 'blog')
            ->andReturn('The subdomain blog.example.com is ready.');
        $helper->shouldReceive('runInput')->once()
            ->withArgs(fn (string $input, string $action): bool => $action === 'dns:zone:sync')
            ->andThrow(new RuntimeException('BIND rejected the zone.'));
        $helper->shouldReceive('run')->once()
            ->with('subdomain:remove', 'blog.example.com')
            ->andReturn('The subdomain blog.example.com is removed.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->from(route('subdomains.index'))
            ->post(route('subdomains.store'), ['website_id' => $site->id, 'prefix' => 'blog'])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('subdomains', 0);
        $this->assertDatabaseMissing('dns_records', ['name' => 'blog']);
    }

    public function test_removing_a_website_removes_its_subdomain_sites(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'shop.example.com');
        Subdomain::create([
            'user_id' => $user->id,
            'website_id' => $site->id,
            'prefix' => 'blog',
            'domain' => 'blog.shop.example.com',
            'root' => 'blog',
        ]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('subdomain:remove', 'blog.shop.example.com')
            ->andReturn('The subdomain is removed.');
        $this->app->instance(PanelHelper::class, $helper);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('delete')->once()->with('shop.example.com', false);
        $sites->shouldReceive('documentRoot')->andReturn('/var/www/shop.example.com/public_html');
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->delete(route('websites.destroy', $site))
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('subdomains', ['domain' => 'blog.shop.example.com']);
        $this->assertDatabaseMissing('websites', ['id' => $site->id]);
    }

    public function test_domain_change_is_refused_while_a_subdomain_exists(): void
    {
        $user = $this->account('account.com');
        $site = $this->site($user, 'shop.example.com');
        Subdomain::create([
            'user_id' => $user->id,
            'website_id' => $site->id,
            'prefix' => 'blog',
            'domain' => 'blog.shop.example.com',
            'root' => 'blog',
        ]);

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->post(route('websites.domain', $site), ['domain' => 'new.example.com'])
            ->assertSessionHas('error');

        $this->assertSame('shop.example.com', $site->fresh()->domain);
    }

    public function test_a_redirect_is_added_and_removed_from_the_domain_page(): void
    {
        $user = $this->account();
        $site = $this->site($user);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('site:extras', 'example.com', 'redirect', '/old', 'https://example.com/new', '301')
            ->andReturn('The rules of example.com are saved.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('redirects.store'), [
                'website_id' => $site->id,
                'path' => '/old',
                'target' => 'https://example.com/new',
                'code' => 301,
            ])
            ->assertRedirect(route('redirects.index'))
            ->assertSessionHas('status');

        $rule = $site->rules()->firstOrFail();

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('site:extras', 'example.com')
            ->andReturn('The rules of example.com are saved.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->get(route('redirects.index'))
            ->assertOk()
            ->assertSee('Redirects')
            ->assertSee('/old')
            ->assertSee('https://example.com/new');

        $this->actingAs($user)
            ->delete(route('redirects.destroy', $rule->id))
            ->assertRedirect(route('redirects.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('site_rules', ['id' => $rule->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'domain.redirect.delete']);
    }

    public function test_a_redirect_with_a_bad_target_is_refused(): void
    {
        $user = $this->account();
        $site = $this->site($user);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('run');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->from(route('redirects.index'))
            ->post(route('redirects.store'), [
                'website_id' => $site->id,
                'path' => '/old',
                'target' => 'not a link',
                'code' => 301,
            ])
            ->assertSessionHasErrors('target');

        $this->assertDatabaseCount('site_rules', 0);
    }

    public function test_redirects_cannot_be_changed_for_another_account(): void
    {
        $owner = $this->account('owner.test');
        $site = $this->site($owner, 'owner.test');
        $other = $this->account('other.test');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('run');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($other)
            ->post(route('redirects.store'), [
                'website_id' => $site->id,
                'path' => '/old',
                'target' => 'https://elsewhere.test',
                'code' => 301,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('site_rules', 0);
    }

    public function test_network_tools_run_a_check_and_refuse_bad_hosts(): void
    {
        $user = $this->account();

        $this->actingAs($user)
            ->get(route('network-tools.index'))
            ->assertOk()
            ->assertSee('Network Tools')
            ->assertSee('Run check');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('network:ping', 'example.com')
            ->andReturn("PING example.com (203.0.113.10): 56 data bytes\n4 packets transmitted, 4 received");
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('network-tools.run'), ['action' => 'ping', 'host' => 'example.com'])
            ->assertOk()
            ->assertSee('4 packets transmitted')
            ->assertSee('Ping for example.com');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('run');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->from(route('network-tools.index'))
            ->post(route('network-tools.run'), ['action' => 'ping', 'host' => 'bad host; id'])
            ->assertSessionHasErrors('host');
    }

    public function test_dnssec_can_be_turned_on_refreshed_and_turned_off(): void
    {
        $user = $this->account();
        $this->site($user);
        $zone = $this->zone();

        $this->actingAs($user)
            ->get(route('dnssec.index'))
            ->assertOk()
            ->assertSee('Manage DNSSEC')
            ->assertSee('example.com')
            ->assertSee('Turn on');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('dns:dnssec-enable', 'example.com')
            ->andReturn("enabled=yes\nds=example.com. IN DS 12345 13 2 ABCDEF\nDNSSEC is on for example.com.");
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('dnssec.enable', $zone))
            ->assertRedirect(route('dnssec.index'))
            ->assertSessionHas('status');

        $zone->refresh();
        $this->assertTrue($zone->dnssec_enabled);
        $this->assertStringContainsString('IN DS 12345', (string) $zone->dnssec_ds);
        $this->assertNotNull($zone->dnssec_checked_at);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('dns:dnssec-ds', 'example.com')
            ->andReturn("enabled=yes\nds=example.com. IN DS 67890 13 2 FEDCBA\n");
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('dnssec.refresh', $zone))
            ->assertRedirect(route('dnssec.index'))
            ->assertSessionHas('status');

        $this->assertStringContainsString('IN DS 67890', (string) $zone->fresh()->dnssec_ds);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('dns:dnssec-disable', 'example.com')
            ->andReturn('DNSSEC is off for example.com.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('dnssec.disable', $zone))
            ->assertRedirect(route('dnssec.index'))
            ->assertSessionHas('status');

        $zone->refresh();
        $this->assertFalse($zone->dnssec_enabled);
        $this->assertNull($zone->dnssec_ds);
        $this->assertDatabaseHas('activity_logs', ['action' => 'dns.dnssec.disable']);
    }

    public function test_a_dnssec_failure_keeps_the_zone_off(): void
    {
        $user = $this->account();
        $this->site($user);
        $zone = $this->zone();

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('dns:dnssec-enable', 'example.com')
            ->andThrow(new RuntimeException('BIND rejected the DNSSEC settings.'));
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->from(route('dnssec.index'))
            ->post(route('dnssec.enable', $zone))
            ->assertSessionHas('error');

        $this->assertFalse($zone->fresh()->dnssec_enabled);
    }

    public function test_an_account_cannot_manage_dnssec_of_another_account(): void
    {
        $owner = $this->account('owner.test');
        $this->site($owner, 'owner.test');
        $zone = $this->zone('owner.test');
        $other = $this->account('other.test');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('run');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($other)
            ->post(route('dnssec.enable', $zone))
            ->assertNotFound();

        $this->actingAs($other)
            ->get(route('dnssec.index'))
            ->assertOk()
            ->assertDontSee('owner.test');

        $this->assertFalse($zone->fresh()->dnssec_enabled);
    }

    public function test_the_dns_zone_settings_page_has_the_new_name(): void
    {
        $user = $this->account();
        $this->site($user);
        $this->zone();

        $this->actingAs($user)
            ->get(route('dns.index'))
            ->assertOk()
            ->assertSee('DNS Zone Settings')
            ->assertSee('example.com');
    }
}
