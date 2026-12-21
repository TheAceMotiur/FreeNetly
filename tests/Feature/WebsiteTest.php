<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\DnsZone;
use App\Models\Mailbox;
use App\Models\User;
use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class WebsiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_create_a_website(): void
    {
        $this->post(route('websites.store'), ['domain' => 'example.com'])
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('websites', 0);
    }

    public function test_a_valid_domain_creates_a_website(): void
    {
        $user = User::factory()->create();
        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->once()->with('example.com')->andReturnFalse();
        $sites->shouldReceive('create')->once()->with('example.com', '8.3');
        $sites->shouldReceive('documentRoot')->andReturn('/var/www/example.com/public_html');
        $this->app->instance(ApacheSites::class, $sites);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runInput')->once()->andReturn('The zone example.com is saved.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('websites.store'), ['domain' => 'Example.com', 'php_version' => '8.3'])
            ->assertRedirect(route('websites.index'));

        $this->assertDatabaseHas('websites', [
            'domain' => 'example.com',
            'document_root' => '/var/www/example.com/public_html',
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('dns_zones', ['domain' => 'example.com']);
    }

    public function test_a_new_website_tries_https_when_the_box_is_ticked(): void
    {
        config(['panel.acme_email' => 'owner@example.com', 'panel.dns_ip' => '']);

        $user = User::factory()->create();
        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->once()->with('example.com')->andReturnFalse();
        $sites->shouldReceive('create')->once()->with('example.com', '8.3');
        $sites->shouldReceive('documentRoot')->andReturn('/var/www/example.com/public_html');
        $sites->shouldReceive('secure')->once()->with('example.com', 'owner@example.com');
        $this->app->instance(ApacheSites::class, $sites);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runInput')->once()->andReturn('The zone example.com is saved.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('websites.store'), ['domain' => 'example.com', 'php_version' => '8.3', 'https' => '1'])
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('websites', ['domain' => 'example.com', 'https' => true]);
    }

    public function test_a_new_website_stays_online_when_the_https_request_fails(): void
    {
        config(['panel.acme_email' => 'owner@example.com', 'panel.dns_ip' => '']);

        $user = User::factory()->create();
        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->once()->with('example.com')->andReturnFalse();
        $sites->shouldReceive('create')->once()->with('example.com', '8.3');
        $sites->shouldReceive('documentRoot')->andReturn('/var/www/example.com/public_html');
        $sites->shouldReceive('secure')->once()->andThrow(new \RuntimeException('Let\'s Encrypt refused the certificate request.'));
        $this->app->instance(ApacheSites::class, $sites);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runInput')->once()->andReturn('The zone example.com is saved.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('websites.store'), ['domain' => 'example.com', 'php_version' => '8.3', 'https' => '1'])
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, 'HTTPS is not on yet'));

        $this->assertDatabaseHas('websites', ['domain' => 'example.com', 'https' => false]);
    }

    public function test_an_invalid_domain_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->post(route('websites.store'), ['domain' => 'not a domain', 'php_version' => '8.3'])
            ->assertRedirect(route('websites.index'))
            ->assertSessionHasErrors('domain');

        $this->assertDatabaseCount('websites', 0);
    }

    public function test_a_duplicate_domain_is_rejected(): void
    {
        $user = User::factory()->create();
        Website::create([
            'domain' => 'example.com',
            'document_root' => '/var/www/example.com/public_html',
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->post(route('websites.store'), ['domain' => 'example.com', 'php_version' => '8.3'])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('websites', 1);
    }

    public function test_the_main_website_of_an_account_cannot_be_deleted(): void
    {
        $user = User::factory()->create(['domain' => 'example.com']);
        $website = Website::create([
            'domain' => 'example.com',
            'document_root' => '/var/www/example.com/public_html',
            'user_id' => $user->id,
        ]);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldNotReceive('delete');
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->delete(route('websites.destroy', $website))
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('websites', ['id' => $website->id]);
    }

    public function test_an_addon_website_can_still_be_deleted(): void
    {
        $user = User::factory()->create(['domain' => 'example.com']);
        $website = Website::create([
            'domain' => 'shop.example.com',
            'document_root' => '/var/www/shop.example.com/public_html',
            'user_id' => $user->id,
        ]);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('delete')->once()->with('shop.example.com', false);
        $sites->shouldReceive('documentRoot')->andReturn('/var/www/shop.example.com/public_html');
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->delete(route('websites.destroy', $website))
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('websites', ['id' => $website->id]);
    }

    public function test_removing_a_website_can_delete_its_files_and_backups(): void
    {
        $user = User::factory()->create(['domain' => 'example.com']);
        $website = Website::create([
            'domain' => 'shop.example.com',
            'document_root' => '/var/www/shop.example.com/public_html',
            'user_id' => $user->id,
        ]);
        $dir = sys_get_temp_dir().'/freenetly-site-backup-'.uniqid();
        mkdir($dir);
        config(['panel.backup_dir' => $dir]);
        $filename = 'site-shop.example.com-20261231-120000.tar.gz';
        file_put_contents($dir.'/'.$filename, 'archive');
        Backup::create([
            'filename' => $filename,
            'kind' => 'site',
            'website_id' => $website->id,
            'size' => 7,
        ]);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('delete')->once()->with('shop.example.com', true);
        $sites->shouldReceive('documentRoot')->andReturn('/var/www/shop.example.com/public_html');
        $this->app->instance(ApacheSites::class, $sites);

        try {
            $this->actingAs($user)
                ->delete(route('websites.destroy', $website), ['delete_files' => '1'])
                ->assertRedirect(route('websites.index'))
                ->assertSessionHas('status');

            $this->assertDatabaseMissing('websites', ['id' => $website->id]);
            $this->assertDatabaseMissing('backups', ['filename' => $filename]);
            $this->assertFileDoesNotExist($dir.'/'.$filename);
        } finally {
            @unlink($dir.'/'.$filename);
            @rmdir($dir);
        }
    }

    public function test_deleting_an_addon_website_removes_its_unused_zone(): void
    {
        $user = User::factory()->create(['domain' => 'example.com']);
        $website = Website::create([
            'domain' => 'shop.example.com',
            'document_root' => '/var/www/shop.example.com/public_html',
            'user_id' => $user->id,
        ]);
        DnsZone::create(['domain' => 'shop.example.com', 'ip' => '203.0.113.10']);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('delete')->once()->with('shop.example.com', false);
        $sites->shouldReceive('documentRoot')->andReturn('/var/www/shop.example.com/public_html');
        $this->app->instance(ApacheSites::class, $sites);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('dns:zone:delete', 'shop.example.com')->andReturn('');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->delete(route('websites.destroy', $website))
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('dns_zones', ['domain' => 'shop.example.com']);
    }

    public function test_an_addon_website_with_a_mailbox_cannot_be_deleted(): void
    {
        $user = User::factory()->create(['domain' => 'example.com']);
        $website = Website::create([
            'domain' => 'shop.example.com',
            'document_root' => '/var/www/shop.example.com/public_html',
            'user_id' => $user->id,
        ]);
        Mailbox::create([
            'website_id' => $website->id,
            'user_id' => $user->id,
            'email' => 'info@shop.example.com',
            'password' => 'x',
            'quota_mb' => 256,
        ]);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldNotReceive('delete');
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->delete(route('websites.destroy', $website))
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('websites', ['id' => $website->id]);
        $this->assertDatabaseHas('mailboxes', ['email' => 'info@shop.example.com']);
    }

    public function test_https_uses_the_site_domain_when_the_acme_email_is_reserved(): void
    {
        config(['panel.acme_email' => 'admin@freenetly.local', 'panel.dns_ip' => '']);

        $user = User::factory()->create();
        $website = Website::create([
            'domain' => 'example.com',
            'document_root' => '/var/www/example.com/public_html',
            'user_id' => $user->id,
        ]);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('secure')->once()->with('example.com', 'admin@example.com');
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->post(route('websites.secure', $website))
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('websites', ['id' => $website->id, 'https' => true]);
    }

    public function test_a_website_can_be_enabled_and_disabled(): void
    {
        $user = User::factory()->create();
        $website = Website::create([
            'domain' => 'example.com',
            'document_root' => '/var/www/example.com/public_html',
            'user_id' => $user->id,
        ]);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('isEnabled')->with('example.com')->andReturnTrue();
        $sites->shouldReceive('disable')->once()->with('example.com');
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->post(route('websites.toggle', $website))
            ->assertRedirect(route('websites.index'));

        $this->assertDatabaseHas('websites', ['id' => $website->id]);
    }
}
