<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\DnsZone;
use App\Models\HostingPackage;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every page must answer without a crash. This test is the walk through the
 * panel that a person does by hand.
 */
class PagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    private const ERROR_WORDS = ['Whoops', 'Server Error', 'SQLSTATE', 'Undefined variable'];

    private function assertPageIsQuiet(string $path): void
    {
        $response = $this->get($path);

        $this->assertContains(
            $response->status(),
            [200, 302],
            'The page '.$path.' answered '.$response->status().'.',
        );

        // The panel log shows raw log lines, so it can hold error words by design.
        if ($path === '/logs') {
            return;
        }

        $body = (string) $response->getContent();

        foreach (self::ERROR_WORDS as $word) {
            $this->assertStringNotContainsString($word, $body, 'The page '.$path.' shows '.$word.'.');
        }
    }

    public function test_every_admin_page_answers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => HostingPackage::default()->id,
        ]);
        $site = Website::create([
            'domain' => 'example.com',
            'document_root' => '/var/www/example.com/public_html',
            'user_id' => $owner->id,
        ]);
        $backup = Backup::create([
            'filename' => 'site-example.com-20261225-030000.tar.gz',
            'kind' => 'site',
            'website_id' => $site->id,
            'size' => 1,
        ]);
        DnsZone::create(['domain' => 'example.com', 'ip' => '203.0.113.10']);

        $this->actingAs($admin);

        $pages = [
            '/',
            '/websites',
            '/php',
            '/websites/'.$site->id.'/logs',
            '/websites/'.$site->id.'/php-settings',
            '/websites/'.$site->id.'/tools',
            '/websites/'.$site->id.'/files',
            '/files',
            '/mail',
            '/databases',
            '/databases/wizard',
            '/databases/remote',
            '/backups',
            '/cron',
            '/services',
            '/wordpress',
            '/ftp',
            '/ftp/add',
            '/ftp/connections',
            '/parked-domains',
            '/dns',
            '/account',
            '/account/activity',
            '/api-tokens',
            '/security',
            '/admin',
            '/logs',
            '/accounts',
            '/admin/resellers',
            '/panel-update',
            '/hosting-packages',
            '/packages',
            '/users',
            '/admin/services',
            '/admin/backups',
            '/admin/backups/'.$backup->id.'/preview',
            '/admin/cron',
            '/admin/mail',
            '/admin/mail-delivery',
            '/admin/dns',
            '/admin/security',
            '/activity',
            '/admin/tasks',
            '/admin/firewall',
            '/admin/certificate',
            '/admin/api',
            '/admin/databases',
            '/admin/databases/wizard',
            '/admin/databases/remote',
        ];

        foreach ($pages as $path) {
            $this->assertPageIsQuiet($path);
        }
    }

    public function test_every_operator_page_answers(): void
    {
        $owner = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => HostingPackage::default()->id,
        ]);
        $site = Website::create([
            'domain' => 'example.com',
            'document_root' => '/var/www/example.com/public_html',
            'user_id' => $owner->id,
        ]);

        $this->actingAs($owner);

        $pages = [
            '/',
            '/websites',
            '/php',
            '/websites/'.$site->id.'/logs',
            '/websites/'.$site->id.'/php-settings',
            '/websites/'.$site->id.'/tools',
            '/websites/'.$site->id.'/files',
            '/files',
            '/mail',
            '/databases',
            '/databases/wizard',
            '/databases/remote',
            '/backups',
            '/cron',
            '/services',
            '/wordpress',
            '/ftp',
            '/ftp/add',
            '/ftp/connections',
            '/parked-domains',
            '/dns',
            '/account',
            '/account/activity',
            '/api-tokens',
            '/security',
        ];

        foreach ($pages as $path) {
            $this->assertPageIsQuiet($path);
        }
    }

    public function test_an_operator_cannot_open_an_admin_page(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        foreach (['/admin', '/accounts', '/users', '/admin/dns', '/panel-update', '/admin/firewall'] as $path) {
            $this->actingAs($operator)->get($path)->assertForbidden();
        }
    }

    public function test_the_error_pages_carry_the_panel_name(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get('/admin')
            ->assertForbidden()
            ->assertSee('FreeNetly')
            ->assertSee('You do not have access to this page.');

        $this->actingAs($operator)
            ->get('/no-such-page')
            ->assertNotFound()
            ->assertSee('FreeNetly')
            ->assertSee('This page does not exist.');
    }

    public function test_the_admin_home_and_mobile_nav_list_every_admin_tool(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk()
            ->assertSee(route('admin.api.index'), false)
            ->assertSee(route('admin.tasks.index'), false)
            ->assertSee(route('admin.cron.index'), false)
            ->assertSee(route('activity.index'), false);
    }

    public function test_a_file_search_without_a_website_sends_the_user_back(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get('/files/search?q=index')
            ->assertRedirect('/files')
            ->assertSessionHas('error');
    }
}
