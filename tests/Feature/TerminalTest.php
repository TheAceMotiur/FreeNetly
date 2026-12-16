<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\HostingPackage;
use App\Models\User;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class TerminalTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_opens_the_terminal_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.terminal.index'))
            ->assertOk()
            ->assertSee('FreeNetly WHM terminal. Type a command and press Enter.')
            ->assertSee('Type clear to empty the screen. Type cd /path to change the folder.')
            ->assertSee('root@')
            ->assertDontSee('{{ $host }}', false);
    }

    public function test_user_cannot_open_or_use_the_terminal(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => HostingPackage::default()->id,
        ]);

        $this->actingAs($user)->get(route('admin.terminal.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.terminal.run'), ['command' => 'id'])->assertForbidden();
        $this->actingAs($user)->getJson(route('admin.terminal.complete', ['token' => '/']))->assertForbidden();
        $this->actingAs($user)->get(route('admin.terminal.download'))->assertForbidden();
    }

    public function test_admin_runs_a_command_and_sees_the_output(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')
                ->once()
                ->with('uptime', 'terminal:run', '/var/www')
                ->andReturn(" 10:00 up 2 days\n[exit code 0]");
        });

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'uptime', 'folder' => '/var/www'])
            ->assertRedirect(route('admin.terminal.index'));

        $this->actingAs($admin)->get(route('admin.terminal.index'))
            ->assertOk()
            ->assertSee('uptime')
            ->assertSee('10:00 up 2 days')
            ->assertSee('/var/www');

        $this->assertTrue(ActivityLog::where('action', 'terminal.run')->exists());
    }

    public function test_the_folder_defaults_to_root(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')
                ->once()
                ->with('pwd', 'terminal:run', '/root')
                ->andReturn("/root\n[exit code 0]");
        });

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'pwd'])
            ->assertRedirect(route('admin.terminal.index'));
    }

    public function test_a_command_is_required(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('runInput');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => ''])
            ->assertSessionHasErrors('command');
    }

    public function test_the_folder_must_be_an_absolute_path(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('runInput');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'id', 'folder' => '../../etc;rm -rf /'])
            ->assertSessionHasErrors('folder');
    }

    public function test_a_helper_error_is_shown_in_the_terminal(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')
                ->once()
                ->andThrow(new \RuntimeException('The folder /nope does not exist.'));
        });

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'ls', 'folder' => '/nope'])
            ->assertRedirect(route('admin.terminal.index'));

        $this->actingAs($admin)->get(route('admin.terminal.index'))
            ->assertOk()
            ->assertSee('Error: The folder /nope does not exist.');
    }

    public function test_cd_changes_the_folder_for_the_next_command(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('runInput');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'cd /tmp', 'folder' => '/root'])
            ->assertRedirect(route('admin.terminal.index'))
            ->assertSessionHas('terminal.folder', '/tmp');

        $this->actingAs($admin)->get(route('admin.terminal.index'))
            ->assertOk()
            ->assertSee('/tmp');
    }

    public function test_cd_cleans_parent_folders(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('runInput');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'cd ../..', 'folder' => '/tmp'])
            ->assertSessionHas('terminal.folder', '/');
    }

    public function test_cd_rejects_shell_characters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('runInput');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'cd /tmp; rm -rf /', 'folder' => '/root'])
            ->assertRedirect(route('admin.terminal.index'))
            ->assertSessionHas('terminal.folder', '/root');

        $this->actingAs($admin)->get(route('admin.terminal.index'))
            ->assertOk()
            ->assertSee('No such folder.');
    }

    public function test_cd_to_a_missing_folder_keeps_the_old_folder(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'cd /no-such-folder-here', 'folder' => '/root'])
            ->assertRedirect(route('admin.terminal.index'))
            ->assertSessionHas('terminal.folder', '/root');

        $this->actingAs($admin)->get(route('admin.terminal.index'))
            ->assertOk()
            ->assertSee('No such folder.');
    }

    public function test_clear_empties_the_screen(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->once()->andReturn("ok\n[exit code 0]");
        });

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'echo ok']);

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'clear'])
            ->assertRedirect(route('admin.terminal.index'));

        $this->actingAs($admin)->get(route('admin.terminal.index'))
            ->assertOk()
            ->assertSee('FreeNetly WHM terminal. Type a command and press Enter.')
            ->assertDontSee('echo ok');
    }

    public function test_the_terminal_keeps_more_than_five_commands(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->times(12)->andReturn("ok\n[exit code 0]");
        });

        for ($i = 1; $i <= 12; $i++) {
            $this->actingAs($admin)
                ->post(route('admin.terminal.run'), ['command' => 'echo '.$i, 'folder' => '/root'])
                ->assertRedirect(route('admin.terminal.index'));
        }

        $response = $this->actingAs($admin)->get(route('admin.terminal.index'))->assertOk();
        $history = $response->viewData('history');

        $this->assertCount(12, $history);
        $this->assertSame('echo 12', $history[0]['command']);
        $response->assertSee('echo 1')->assertSee('echo 12');
    }

    public function test_old_output_is_dropped_when_the_history_is_too_large(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->andReturn(str_repeat('x', 50000));
        });

        for ($i = 1; $i <= 12; $i++) {
            $this->actingAs($admin)
                ->post(route('admin.terminal.run'), ['command' => 'echo '.$i, 'folder' => '/root']);
        }

        $response = $this->actingAs($admin)->get(route('admin.terminal.index'))->assertOk();
        $history = $response->viewData('history');
        $bytes = array_sum(array_map(fn (array $entry): int => strlen((string) $entry['output']), $history));

        $this->assertLessThanOrEqual(400000, $bytes);
        $this->assertGreaterThan(1, count($history));
        $this->assertLessThan(12, count($history));
        $this->assertSame('echo 12', $history[0]['command']);
    }

    public function test_tab_completion_lists_matching_folders(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('run')
                ->once()
                ->with('terminal:complete', '/var', 'ww')
                ->andReturn("www\nwww2");
        });

        $this->actingAs($admin)
            ->getJson(route('admin.terminal.complete', ['token' => '/var/ww', 'folder' => '/root']))
            ->assertOk()
            ->assertExactJson(['matches' => ['/var/www', '/var/www2']]);
    }

    public function test_tab_completion_works_in_the_current_folder(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('run')
                ->once()
                ->with('terminal:complete', '/root', 'ww')
                ->andReturn('www');
        });

        $this->actingAs($admin)
            ->getJson(route('admin.terminal.complete', ['token' => 'ww', 'folder' => '/root']))
            ->assertOk()
            ->assertExactJson(['matches' => ['www']]);
    }

    public function test_tab_completion_rejects_bad_names(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('run');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($admin)
            ->getJson(route('admin.terminal.complete', ['token' => '/var/ww;rm', 'folder' => '/root']))
            ->assertOk()
            ->assertExactJson(['matches' => []]);
    }

    public function test_admin_downloads_the_terminal_output(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')
                ->once()
                ->with('echo hi', 'terminal:run', '/tmp')
                ->andReturn("hi\n[exit code 0]");
        });

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'echo hi', 'folder' => '/tmp']);

        $response = $this->actingAs($admin)->get(route('admin.terminal.download'))->assertOk();
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="terminal-', (string) $response->headers->get('Content-Disposition'));
        $response->assertSee(':/tmp# echo hi');
        $response->assertSee('hi');
        $response->assertSee('[exit code 0]');
    }

    public function test_tab_completion_returns_no_matches_when_the_helper_fails(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('run')
                ->once()
                ->andThrow(new \RuntimeException('The folder /nope does not exist.'));
        });

        $this->actingAs($admin)
            ->getJson(route('admin.terminal.complete', ['token' => '/nope/ab', 'folder' => '/root']))
            ->assertOk()
            ->assertExactJson(['matches' => []]);
    }
}
