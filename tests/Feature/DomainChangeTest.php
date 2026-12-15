<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\DnsZone;
use App\Models\HostingPackage;
use App\Models\Mailbox;
use App\Models\User;
use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\BackupService;
use App\Services\DnsZones;
use App\Services\PanelHelper;
use App\Services\SiteRules;
use App\Services\SiteUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class DomainChangeTest extends TestCase
{
    use RefreshDatabase;

    private function account(): User
    {
        return User::factory()->create([
            'role' => 'operator',
            'domain' => 'account.com',
            'package_id' => HostingPackage::default()->id,
        ]);
    }

    private function site(User $user, string $domain, array $extra = []): Website
    {
        return Website::create($extra + [
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
        ]);
    }

    private function mockTheChange(): void
    {
        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->andReturnFalse();
        $sites->shouldReceive('create')->once()->with('new.example.com', '8.3');
        $sites->shouldReceive('configurePhp')->once()->with(
            'new.example.com', '8.3', 256, 120, 64, 8, null,
        );
        $sites->shouldReceive('documentRoot')->with('new.example.com')
            ->andReturn('/var/www/new.example.com/public_html');
        $sites->shouldReceive('delete')->once()->with('old.example.com');
        $this->app->instance(ApacheSites::class, $sites);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('site:clone', 'old.example.com', 'new.example.com')
            ->andReturn('');
        $this->app->instance(PanelHelper::class, $helper);

        $backups = Mockery::mock(BackupService::class);
        $backups->shouldReceive('createSite')->once()->andReturn(Backup::create([
            'filename' => 'site-old.example.com-20261225-030000.tar.gz',
            'kind' => 'site',
            'size' => 1,
        ]));
        $this->app->instance(BackupService::class, $backups);

        $dns = Mockery::mock(DnsZones::class);
        $dns->shouldReceive('createIfMissing')->andReturn(new DnsZone(['domain' => 'new.example.com']));
        $this->app->instance(DnsZones::class, $dns);

        $rules = Mockery::mock(SiteRules::class);
        $rules->shouldReceive('apply')->once();
        $this->app->instance(SiteRules::class, $rules);
    }

    public function test_a_site_moves_to_a_new_domain(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'old.example.com');

        $this->mockTheChange();

        $this->actingAs($user)
            ->post(route('websites.domain', $site), ['domain' => 'new.example.com'])
            ->assertSessionHas('status');

        $fresh = $site->fresh();

        $this->assertSame('new.example.com', $fresh->domain);
        $this->assertSame('/var/www/new.example.com/public_html', $fresh->document_root);
        $this->assertSame(SiteUser::forDomain('new.example.com'), $fresh->system_user);
        $this->assertFalse($fresh->https);
        $this->assertDatabaseHas('activity_logs', ['action' => 'site.domain']);
    }

    public function test_the_main_site_of_an_account_cannot_change(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'domain' => 'account.com',
            'package_id' => HostingPackage::default()->id,
        ]);
        $site = $this->site($user, 'account.com');

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->post(route('websites.domain', $site), ['domain' => 'new.example.com'])
            ->assertSessionHas('error');

        $this->assertSame('account.com', $site->fresh()->domain);
    }

    public function test_a_site_with_https_cannot_change(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'old.example.com', ['https' => true]);

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->post(route('websites.domain', $site), ['domain' => 'new.example.com'])
            ->assertSessionHas('error');

        $this->assertSame('old.example.com', $site->fresh()->domain);
    }

    public function test_a_site_with_mail_cannot_change(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'old.example.com');

        Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'info@old.example.com',
            'password' => 'x',
            'quota_mb' => 256,
        ]);

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->post(route('websites.domain', $site), ['domain' => 'new.example.com'])
            ->assertSessionHas('error');

        $this->assertSame('old.example.com', $site->fresh()->domain);
    }

    public function test_a_domain_that_is_used_cannot_be_taken(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'old.example.com');
        $this->site($user, 'new.example.com');

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->post(route('websites.domain', $site), ['domain' => 'new.example.com'])
            ->assertSessionHas('error');

        $this->assertSame('old.example.com', $site->fresh()->domain);
    }
}
