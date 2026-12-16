<?php

namespace Tests\Feature;

use App\Models\HostingPackage;
use App\Models\User;
use App\Models\Website;
use App\Services\ApacheSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class PhpSelectorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'panel.default_php' => '8.3',
            'panel.php_versions_glob' => '/nonexistent/php/*/fpm/php-fpm.conf',
            'panel.php_mods_root' => '/nonexistent/php',
        ]);
    }

    private function account(string $domain = 'example.com'): User
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'domain' => $domain,
            'package_id' => HostingPackage::default()->id,
        ]);

        Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
        ]);

        return $user;
    }

    private function site(string $domain): Website
    {
        return Website::where('domain', $domain)->firstOrFail();
    }

    private function settings(array $extra = []): array
    {
        return $extra + [
            'php_version' => '8.3',
            'php_memory_mb' => 512,
            'php_max_execution' => 300,
            'php_upload_mb' => 128,
            'php_max_children' => 10,
        ];
    }

    public function test_guests_cannot_open_or_save_the_php_selector(): void
    {
        $user = User::factory()->create();
        $site = Website::create([
            'domain' => 'example.com',
            'document_root' => '/var/www/example.com/public_html',
            'user_id' => $user->id,
        ]);

        $this->get('/php')->assertRedirect(route('login'));

        $this->post(route('websites.php-selector.update', $site), $this->settings())
            ->assertRedirect(route('login'));
    }

    public function test_an_account_sees_only_own_sites_in_the_php_selector(): void
    {
        $mine = $this->account('mine.test');
        $this->account('other.test');

        $this->actingAs($mine)
            ->get(route('php-selector.index'))
            ->assertOk()
            ->assertSee('PHP selector')
            ->assertSee('mine.test')
            ->assertSee('MySQLi')
            ->assertSee('Server default')
            ->assertDontSee('other.test');
    }

    public function test_the_selector_lists_ioncube_and_turns_it_off(): void
    {
        $root = sys_get_temp_dir().'/freenetly-php-'.bin2hex(random_bytes(4));
        mkdir($root.'/8.3/mods-available', 0755, true);
        mkdir($root.'/8.3/fpm/conf.d', 0755, true);
        file_put_contents($root.'/8.3/mods-available/ioncube.ini', "; test\n");
        file_put_contents($root.'/8.3/mods-available/mysqli.ini', "; test\n");
        symlink('../mods-available/ioncube.ini', $root.'/8.3/fpm/conf.d/00-ioncube.ini');
        symlink('../mods-available/mysqli.ini', $root.'/8.3/fpm/conf.d/20-mysqli.ini');
        config(['panel.php_mods_root' => $root]);

        try {
            $user = $this->account();
            $site = $this->site('example.com');

            $this->actingAs($user)
                ->get(route('php-selector.index'))
                ->assertOk()
                ->assertSee('ionCube Loader')
                ->assertSee('value="ioncube"', false);

            $sites = Mockery::mock(ApacheSites::class);
            $sites->shouldReceive('configurePhp')
                ->once()
                ->with('example.com', '8.3', 512, 300, 128, 10, ['mysqli']);
            $this->app->instance(ApacheSites::class, $sites);

            $this->actingAs($user)
                ->post(route('websites.php-selector.update', $site), $this->settings([
                    'php_extensions_mode' => 'custom',
                    'php_extensions' => ['mysqli'],
                ]))
                ->assertRedirect(route('php-selector.index'));

            $this->assertSame(['mysqli'], $site->fresh()->php_extensions);
        } finally {
            @unlink($root.'/8.3/fpm/conf.d/00-ioncube.ini');
            @unlink($root.'/8.3/fpm/conf.d/20-mysqli.ini');
            @unlink($root.'/8.3/mods-available/ioncube.ini');
            @unlink($root.'/8.3/mods-available/mysqli.ini');
            @rmdir($root.'/8.3/fpm/conf.d');
            @rmdir($root.'/8.3/fpm');
            @rmdir($root.'/8.3/mods-available');
            @rmdir($root.'/8.3');
            @rmdir($root);
        }
    }

    public function test_an_account_saves_the_default_php_configuration(): void
    {
        $user = $this->account();
        $site = $this->site('example.com');

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('configurePhp')
            ->once()
            ->with('example.com', '8.3', 512, 300, 128, 10, null);
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->post(route('websites.php-selector.update', $site), $this->settings([
                'php_extensions_mode' => 'default',
                'php_extensions' => ['mysqli'],
            ]))
            ->assertRedirect(route('php-selector.index'))
            ->assertSessionHas('status');

        $site->refresh();

        $this->assertSame(512, $site->php_memory_mb);
        $this->assertSame(300, $site->php_max_execution);
        $this->assertSame(128, $site->php_upload_mb);
        $this->assertSame(10, $site->php_max_children);
        $this->assertNull($site->php_extensions);
        $this->assertDatabaseHas('activity_logs', ['action' => 'site.php-selector']);
    }

    public function test_an_account_saves_custom_php_extensions(): void
    {
        $user = $this->account();
        $site = $this->site('example.com');

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('configurePhp')
            ->once()
            ->with('example.com', '8.3', 512, 300, 128, 10, ['mysqli', 'curl', 'mbstring']);
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->post(route('websites.php-selector.update', $site), $this->settings([
                'php_extensions_mode' => 'custom',
                'php_extensions' => ['mysqli', 'curl', 'mbstring'],
            ]))
            ->assertRedirect(route('php-selector.index'))
            ->assertSessionHas('status');

        $this->assertSame(['mysqli', 'curl', 'mbstring'], $site->fresh()->php_extensions);
    }

    public function test_a_custom_extension_set_can_be_empty(): void
    {
        $user = $this->account();
        $site = $this->site('example.com');

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('configurePhp')
            ->once()
            ->with('example.com', '8.3', 512, 300, 128, 10, []);
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->post(route('websites.php-selector.update', $site), $this->settings([
                'php_extensions_mode' => 'custom',
            ]))
            ->assertRedirect(route('php-selector.index'));

        $this->assertSame([], $site->fresh()->php_extensions);
    }

    public function test_an_unknown_or_bad_extension_is_rejected(): void
    {
        $user = $this->account();
        $site = $this->site('example.com');

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldNotReceive('configurePhp');
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->from(route('php-selector.index'))
            ->post(route('websites.php-selector.update', $site), $this->settings([
                'php_extensions_mode' => 'custom',
                'php_extensions' => ['mysqli', 'not_a_module'],
            ]))
            ->assertSessionHasErrors('php_extensions');

        $this->actingAs($user)
            ->from(route('php-selector.index'))
            ->post(route('websites.php-selector.update', $site), $this->settings([
                'php_extensions_mode' => 'custom',
                'php_extensions' => ['mysqli;id'],
            ]))
            ->assertSessionHasErrors('php_extensions.0');

        $this->actingAs($user)
            ->from(route('php-selector.index'))
            ->post(route('websites.php-selector.update', $site), $this->settings([
                'php_extensions_mode' => 'take_all',
            ]))
            ->assertSessionHasErrors('php_extensions_mode');

        $this->assertNull($site->fresh()->php_extensions);
    }

    public function test_an_account_cannot_change_another_accounts_website(): void
    {
        $mine = $this->account('mine.test');
        $this->account('other.test');
        $other = $this->site('other.test');

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldNotReceive('configurePhp');
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($mine)
            ->post(route('websites.php-selector.update', $other), $this->settings([
                'php_extensions_mode' => 'custom',
                'php_extensions' => ['mysqli'],
            ]))
            ->assertForbidden();

        $this->assertNull($other->fresh()->php_extensions);
    }

    public function test_an_admin_can_change_a_site_php_configuration(): void
    {
        $this->account();
        $site = $this->site('example.com');
        $admin = User::factory()->create(['role' => 'admin']);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('configurePhp')->once();
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($admin)
            ->post(route('websites.php-selector.update', $site), $this->settings([
                'php_extensions_mode' => 'custom',
                'php_extensions' => ['mysqli'],
            ]))
            ->assertRedirect(route('php-selector.index'))
            ->assertSessionHas('status');

        $this->assertSame(['mysqli'], $site->fresh()->php_extensions);
    }

    public function test_an_admin_uses_the_php_selector_on_the_admin_route(): void
    {
        $this->account();
        $site = $this->site('example.com');
        $admin = User::factory()->create(['role' => 'admin']);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('configurePhp')->once();
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($admin)
            ->get(route('admin.php-selector.index'))
            ->assertOk()
            ->assertSee('example.com')
            ->assertSee(route('admin.php-selector.update', $site), false);

        $this->actingAs($admin)
            ->post(route('admin.php-selector.update', $site), $this->settings([
                'php_extensions_mode' => 'custom',
                'php_extensions' => ['mysqli'],
            ]))
            ->assertRedirect(route('admin.php-selector.index'))
            ->assertSessionHas('status');

        $this->assertSame(['mysqli'], $site->fresh()->php_extensions);
    }

    public function test_a_helper_error_keeps_the_old_configuration(): void
    {
        $user = $this->account();
        $site = $this->site('example.com');

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('configurePhp')
            ->once()
            ->andThrow(new RuntimeException('The PHP service did not start.'));
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($user)
            ->from(route('php-selector.index'))
            ->post(route('websites.php-selector.update', $site), $this->settings([
                'php_memory_mb' => 1024,
                'php_extensions_mode' => 'custom',
                'php_extensions' => ['mysqli'],
            ]))
            ->assertSessionHas('error');

        $site->refresh();

        $this->assertSame(256, $site->php_memory_mb);
        $this->assertNull($site->php_extensions);
    }
}
