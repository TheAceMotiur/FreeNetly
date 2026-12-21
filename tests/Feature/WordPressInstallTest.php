<?php

namespace Tests\Feature;

use App\Jobs\RunPanelTask;
use App\Models\HostingPackage;
use App\Models\ManagedDatabase;
use App\Models\PanelTask;
use App\Models\User;
use App\Models\Website;
use App\Services\ManagedDatabases;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class WordPressInstallTest extends TestCase
{
    use RefreshDatabase;

    public function test_install_options_are_saved_in_the_queued_task(): void
    {
        Queue::fake();

        [$user, $site] = $this->owner();

        $this->actingAs($user)
            ->post(route('wordpress.store'), [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
                'admin_user' => 'editor',
                'admin_password' => 'StrongPass1234',
                'locale' => 'de_DE',
                'table_prefix' => 'my_',
                'noindex' => '1',
            ])
            ->assertSessionHas('status');

        $task = PanelTask::where('type', 'wordpress')->firstOrFail();

        $this->assertSame('editor', $task->payload['admin_user']);
        $this->assertSame('StrongPass1234', $task->payload['admin_password']);
        $this->assertSame('de_DE', $task->payload['locale']);
        $this->assertSame('my_', $task->payload['table_prefix']);
        $this->assertSame(0, $task->payload['blog_public']);
        Queue::assertPushed(RunPanelTask::class);
    }

    public function test_defaults_are_used_for_empty_options(): void
    {
        Queue::fake();

        [$user, $site] = $this->owner();

        $this->actingAs($user)
            ->post(route('wordpress.store'), [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
            ])
            ->assertSessionHas('status');

        $task = PanelTask::where('type', 'wordpress')->firstOrFail();

        $this->assertSame('admin', $task->payload['admin_user']);
        $this->assertSame('en_US', $task->payload['locale']);
        $this->assertSame('wp_', $task->payload['table_prefix']);
        $this->assertSame(1, $task->payload['blog_public']);
        $this->assertGreaterThanOrEqual(12, strlen((string) $task->payload['admin_password']));
    }

    public function test_a_short_admin_password_is_refused(): void
    {
        Queue::fake();

        [$user, $site] = $this->owner();

        $this->actingAs($user)
            ->from(route('wordpress.index'))
            ->post(route('wordpress.store'), [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
                'admin_password' => 'short',
            ])
            ->assertSessionHasErrors('admin_password');

        $this->assertDatabaseCount('panel_tasks', 0);
        Queue::assertNothingPushed();
    }

    public function test_a_password_without_numbers_is_refused(): void
    {
        Queue::fake();

        [$user, $site] = $this->owner();

        $this->actingAs($user)
            ->from(route('wordpress.index'))
            ->post(route('wordpress.store'), [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
                'admin_password' => 'OnlyLettersHere',
            ])
            ->assertSessionHasErrors('admin_password');
    }

    public function test_an_unknown_language_is_refused(): void
    {
        Queue::fake();

        [$user, $site] = $this->owner();

        $this->actingAs($user)
            ->from(route('wordpress.index'))
            ->post(route('wordpress.store'), [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
                'locale' => 'xx_XX',
            ])
            ->assertSessionHasErrors('locale');
    }

    public function test_a_bad_admin_user_and_table_prefix_are_refused(): void
    {
        Queue::fake();

        [$user, $site] = $this->owner();

        $this->actingAs($user)
            ->from(route('wordpress.index'))
            ->post(route('wordpress.store'), [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
                'admin_user' => 'Admin User',
                'table_prefix' => 'bad-prefix',
            ])
            ->assertSessionHasErrors(['admin_user', 'table_prefix']);
    }

    public function test_the_job_passes_the_options_to_the_helper(): void
    {
        [$user, $site] = $this->owner();

        $task = PanelTask::create([
            'user_id' => $user->id,
            'type' => 'wordpress',
            'status' => 'queued',
            'payload' => [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
                'name' => 'wp_example_ab12',
                'admin_user' => 'editor',
                'admin_password' => 'StrongPass1234',
                'locale' => 'de_DE',
                'table_prefix' => 'my_',
                'blog_public' => 0,
            ],
        ]);

        $databases = Mockery::mock(ManagedDatabases::class);
        $databases->shouldReceive('create')->once()->with('wp_example_ab12')->andReturn('db-password');
        $databases->shouldReceive('username')->andReturn('wp_example_ab12_u');
        $this->app->instance(ManagedDatabases::class, $databases);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runLong')->once()
            ->with(
                'wp:install',
                'example.com',
                'wp_example_ab12',
                'wp_example_ab12_u',
                'db-password',
                'Example site',
                'owner@example.com',
                'StrongPass1234',
                'editor',
                'de_DE',
                'my_',
                '0',
            )
            ->andReturn('WordPress is installed.');
        $this->app->instance(PanelHelper::class, $helper);

        (new RunPanelTask($task->id))->handle($helper, $databases);

        $task = $task->fresh();
        $this->assertSame('ok', $task->status);
        $this->assertSame('editor', $task->result['user']);
        $this->assertSame('de_DE', $task->result['locale']);
    }

    public function test_the_job_uses_default_options_for_an_old_task(): void
    {
        [$user, $site] = $this->owner();

        $task = PanelTask::create([
            'user_id' => $user->id,
            'type' => 'wordpress',
            'status' => 'queued',
            'payload' => [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
                'name' => 'wp_example_ab12',
                'admin_password' => 'WordPressPass1',
            ],
        ]);

        $databases = Mockery::mock(ManagedDatabases::class);
        $databases->shouldReceive('create')->once()->andReturn('db-password');
        $databases->shouldReceive('username')->andReturn('wp_example_ab12_u');
        $this->app->instance(ManagedDatabases::class, $databases);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runLong')->once()
            ->with(
                'wp:install',
                'example.com',
                'wp_example_ab12',
                'wp_example_ab12_u',
                'db-password',
                'Example site',
                'owner@example.com',
                'WordPressPass1',
                'admin',
                'en_US',
                'wp_',
                '1',
            )
            ->andReturn('WordPress is installed.');
        $this->app->instance(PanelHelper::class, $helper);

        (new RunPanelTask($task->id))->handle($helper, $databases);

        $this->assertSame('ok', $task->fresh()->status);
        $this->assertSame('admin', $task->fresh()->result['user']);
    }

    public function test_the_job_refuses_a_bad_admin_user(): void
    {
        [$user, $site] = $this->owner();

        $task = PanelTask::create([
            'user_id' => $user->id,
            'type' => 'wordpress',
            'status' => 'queued',
            'payload' => [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
                'name' => 'wp_example_ab12',
                'admin_user' => '../bad',
                'admin_password' => 'WordPressPass1',
            ],
        ]);

        $databases = Mockery::mock(ManagedDatabases::class);
        $databases->shouldNotReceive('create');
        $this->app->instance(ManagedDatabases::class, $databases);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('runLong');
        $this->app->instance(PanelHelper::class, $helper);

        (new RunPanelTask($task->id))->handle($helper, $databases);

        $this->assertSame('failed', $task->fresh()->status);
        $this->assertStringContainsString('admin user', (string) $task->fresh()->message);
    }

    public function test_the_job_checks_the_database_limit_again(): void
    {
        [$user, $site] = $this->owner();
        $package = HostingPackage::default();
        $package->update(['mysql_databases' => 1]);
        $user->update(['package_id' => $package->id]);

        ManagedDatabase::create([
            'name' => 'existing_db',
            'username' => 'existing_db_u',
            'user_id' => $user->id,
        ]);

        $task = PanelTask::create([
            'user_id' => $user->id,
            'type' => 'wordpress',
            'status' => 'queued',
            'payload' => [
                'website_id' => $site->id,
                'title' => 'Example site',
                'email' => 'owner@example.com',
                'name' => 'wp_example_ab12',
                'admin_password' => 'WordPressPass1',
            ],
        ]);

        $databases = Mockery::mock(ManagedDatabases::class);
        $databases->shouldNotReceive('create');
        $this->app->instance(ManagedDatabases::class, $databases);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('runLong');
        $this->app->instance(PanelHelper::class, $helper);

        (new RunPanelTask($task->id))->handle($helper, $databases);

        $this->assertSame('failed', $task->fresh()->status);
        $this->assertStringContainsString('allows 1 MySQL database', (string) $task->fresh()->message);
        $this->assertDatabaseMissing('managed_databases', ['name' => 'wp_example_ab12']);
    }

    public function test_an_installed_wordpress_shows_an_uninstall_button(): void
    {
        [$user, $site] = $this->owner();

        PanelTask::create([
            'user_id' => $user->id,
            'type' => 'wordpress',
            'status' => 'ok',
            'payload' => [
                'website_id' => $site->id,
                'name' => 'wp_example_ab12',
                'admin_user' => 'editor',
            ],
            'result' => [
                'url' => 'http://example.com/wp-admin',
                'user' => 'editor',
                'database' => 'wp_example_ab12',
            ],
            'finished_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('wordpress.index'))
            ->assertOk()
            ->assertSee('Installed WordPress')
            ->assertSee('Uninstall WordPress')
            ->assertSee('editor')
            ->assertSee('wp_example_ab12');
    }

    public function test_a_user_cannot_uninstall_wordpress_of_another_site(): void
    {
        Queue::fake();

        [$owner, $site] = $this->owner();
        $other = User::factory()->create(['role' => 'operator', 'package_id' => HostingPackage::default()->id]);

        $this->actingAs($other)
            ->post(route('wordpress.uninstall', $site))
            ->assertForbidden();

        $this->assertDatabaseCount('panel_tasks', 0);
        Queue::assertNothingPushed();
    }

    public function test_an_uninstall_without_an_install_is_refused(): void
    {
        Queue::fake();

        [$user, $site] = $this->owner();

        $this->actingAs($user)
            ->from(route('wordpress.index'))
            ->post(route('wordpress.uninstall', $site))
            ->assertSessionHas('error', 'No WordPress install was found for example.com.');

        $this->assertDatabaseCount('panel_tasks', 0);
        Queue::assertNothingPushed();
    }

    public function test_an_uninstall_is_queued_and_a_second_one_is_refused(): void
    {
        Queue::fake();

        [$user, $site] = $this->owner();
        ManagedDatabase::create(['name' => 'wp_example_ab12', 'username' => 'wp_example_ab12_u', 'user_id' => $user->id]);

        PanelTask::create([
            'user_id' => $user->id,
            'type' => 'wordpress',
            'status' => 'ok',
            'payload' => ['website_id' => $site->id, 'name' => 'wp_example_ab12'],
            'result' => ['database' => 'wp_example_ab12', 'user' => 'admin'],
            'finished_at' => now(),
        ]);

        $this->actingAs($user)
            ->from(route('wordpress.index'))
            ->post(route('wordpress.uninstall', $site))
            ->assertSessionHas('status', 'The WordPress uninstall is queued. This page shows the result when it is done.');

        $task = PanelTask::where('type', 'wordpress-uninstall')->firstOrFail();

        $this->assertSame('queued', $task->status);
        $this->assertSame($site->id, $task->payload['website_id']);
        $this->assertSame('wp_example_ab12', $task->payload['database']);
        $this->assertSame('wp_example_ab12_u', $task->payload['database_user']);
        Queue::assertPushed(RunPanelTask::class);

        $this->actingAs($user)
            ->from(route('wordpress.index'))
            ->post(route('wordpress.uninstall', $site))
            ->assertSessionHas('error', 'A WordPress uninstall is already queued for example.com.');

        $this->assertDatabaseCount('panel_tasks', 2);
    }

    public function test_the_uninstall_job_removes_the_files_and_the_database(): void
    {
        [$user, $site] = $this->owner();
        ManagedDatabase::create(['name' => 'wp_example_ab12', 'username' => 'wp_example_ab12_u', 'user_id' => $user->id]);

        $task = PanelTask::create([
            'user_id' => $user->id,
            'type' => 'wordpress-uninstall',
            'status' => 'queued',
            'payload' => [
                'website_id' => $site->id,
                'database' => 'wp_example_ab12',
                'database_user' => 'wp_example_ab12_u',
            ],
        ]);

        $databases = Mockery::mock(ManagedDatabases::class);
        $databases->shouldReceive('drop')->once()->with('wp_example_ab12', 'wp_example_ab12_u')->andReturnNull();
        $this->app->instance(ManagedDatabases::class, $databases);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runLong')->once()
            ->with('wp:uninstall', 'example.com')
            ->andReturn('The WordPress files are removed from example.com.');
        $this->app->instance(PanelHelper::class, $helper);

        (new RunPanelTask($task->id))->handle($helper, $databases);

        $task = $task->fresh();
        $this->assertSame('ok', $task->status);
        $this->assertStringContainsString('WordPress is removed from example.com.', (string) $task->message);
        $this->assertDatabaseCount('managed_databases', 0);
    }

    public function test_the_uninstall_job_keeps_the_database_when_the_files_fail(): void
    {
        [$user, $site] = $this->owner();
        ManagedDatabase::create(['name' => 'wp_example_ab12', 'username' => 'wp_example_ab12_u', 'user_id' => $user->id]);

        $task = PanelTask::create([
            'user_id' => $user->id,
            'type' => 'wordpress-uninstall',
            'status' => 'queued',
            'payload' => ['website_id' => $site->id, 'database' => 'wp_example_ab12'],
        ]);

        $databases = Mockery::mock(ManagedDatabases::class);
        $databases->shouldNotReceive('drop');
        $this->app->instance(ManagedDatabases::class, $databases);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runLong')->once()
            ->andThrow(new \RuntimeException('No WordPress install was found in the site folder.'));
        $this->app->instance(PanelHelper::class, $helper);

        (new RunPanelTask($task->id))->handle($helper, $databases);

        $this->assertSame('failed', $task->fresh()->status);
        $this->assertDatabaseCount('managed_databases', 1);
    }

    /**
     * @return array{0: User, 1: Website}
     */
    private function owner(): array
    {
        $package = HostingPackage::default();
        $user = User::factory()->create(['role' => 'operator', 'package_id' => $package->id, 'domain' => 'example.com']);
        $site = Website::create([
            'domain' => 'example.com',
            'document_root' => '/var/www/example.com/public_html',
            'user_id' => $user->id,
        ]);

        return [$user, $site];
    }
}
