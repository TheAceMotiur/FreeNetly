<?php

namespace Tests\Feature;

use App\Models\HostingPackage;
use App\Models\Subdomain;
use App\Models\User;
use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\DiskQuota;
use App\Services\PanelCertificate;
use App\Services\SiteCertificates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SslPageTest extends TestCase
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

    private function site(User $user, string $domain = 'example.com', bool $https = false): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
            'https' => $https,
        ]);
    }

    public function test_the_user_ssl_page_lists_sites_subdomains_and_certificates(): void
    {
        $user = $this->account();
        $this->site($user, 'example.com', true);
        Subdomain::create([
            'user_id' => $user->id,
            'website_id' => Website::where('domain', 'example.com')->firstOrFail()->id,
            'prefix' => 'blog',
            'domain' => 'blog.example.com',
            'root' => 'blog',
            'https' => false,
        ]);

        $this->mock(SiteCertificates::class, function ($mock) {
            $mock->shouldReceive('list')->once()->andReturn([[
                'domain' => 'example.com',
                'file' => '/etc/letsencrypt/live/example.com/fullchain.pem',
                'present' => true,
                'days' => 80,
                'until' => '2027-03-01 00:00:00',
            ]]);
        });

        $this->actingAs($user)
            ->get(route('ssl.index'))
            ->assertOk()
            ->assertSee('SSL / HTTPS')
            ->assertSee('example.com')
            ->assertSee('blog.example.com')
            ->assertSee('HTTPS on')
            ->assertSee('Enable HTTPS')
            ->assertSee('80 days');
    }

    public function test_the_whm_ssl_page_shows_the_panel_certificate(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(SiteCertificates::class, function ($mock) {
            $mock->shouldReceive('list')->once()->andReturn([]);
        });

        $this->mock(PanelCertificate::class, function ($mock) {
            $mock->shouldReceive('status')->once()->andReturn([
                'present' => true,
                'subject' => 'CN=panel.example.com',
                'issuer' => 'C=US, O=Let\'s Encrypt',
                'until' => '2027-03-01 00:00:00',
                'days' => 70,
                'self_signed' => false,
                'hostname' => 'panel.example.com',
            ]);
        });

        $this->actingAs($admin)
            ->get(route('admin.ssl.index'))
            ->assertOk()
            ->assertSee('Panel certificate (user panel and WHM)')
            ->assertSee('trusted')
            ->assertSee('Renew site certificates now')
            ->assertSee('SSL / HTTPS');
    }

    public function test_a_user_can_enable_https_from_the_ssl_page(): void
    {
        config(['panel.acme_email' => 'owner@example.com', 'panel.dns_ip' => '']);

        $user = $this->account();
        $site = $this->site($user);

        $this->mock(ApacheSites::class, function ($mock) use ($site) {
            $mock->shouldReceive('secure')->once()->with($site->domain, 'owner@example.com');
        });

        $this->actingAs($user)
            ->post(route('ssl.websites.secure', $site))
            ->assertRedirect(route('ssl.index'))
            ->assertSessionHas('status', 'HTTPS is on for example.com. The certificate renews automatically.');

        $this->assertTrue($site->fresh()->https);
    }

    public function test_a_user_cannot_enable_https_for_another_account_site(): void
    {
        $owner = $this->account('owner.test');
        $site = $this->site($owner, 'owner.test');
        $other = $this->account('other.test');

        $this->mock(ApacheSites::class, function ($mock) {
            $mock->shouldNotReceive('secure');
        });

        $this->actingAs($other)
            ->post(route('ssl.websites.secure', $site))
            ->assertForbidden();
    }

    public function test_the_accounts_page_shows_enable_https_for_the_account_site(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = $this->account('onenetly.com');
        $this->site($account, 'onenetly.com');

        $this->mock(DiskQuota::class, function ($mock) {
            $mock->shouldReceive('status')->once()->andReturn([
                'fstype' => 'ext4',
                'tools' => true,
                'mounted' => true,
                'active' => false,
            ]);
        });

        $this->actingAs($admin)
            ->get(route('accounts.index'))
            ->assertOk()
            ->assertSee('Enable HTTPS')
            ->assertSee('SSL / HTTPS');
    }
}
