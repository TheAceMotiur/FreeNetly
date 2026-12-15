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
            ->assertSee('Run a command')
            ->assertSee('No command has run yet.');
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
            ->assertRedirect(route('admin.terminal.index'))
            ->assertSessionHas('status', 'The command finished.');

        $this->actingAs($admin)->get(route('admin.terminal.index'))
            ->assertOk()
            ->assertSee('$ uptime')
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

    public function test_a_helper_error_is_shown_to_the_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')
                ->once()
                ->andThrow(new \RuntimeException('The folder /nope does not exist.'));
        });

        $this->actingAs($admin)
            ->post(route('admin.terminal.run'), ['command' => 'ls', 'folder' => '/nope'])
            ->assertRedirect(route('admin.terminal.index'))
            ->assertSessionHas('error', 'The command did not run: The folder /nope does not exist.');
    }
}
