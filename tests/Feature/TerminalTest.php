<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\HostingPackage;
use App\Models\User;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class TerminalTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_opens_the_terminal_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.terminal.index'))
            ->assertOk()
            ->assertSee('FreeNetly WHM Terminal')
            ->assertSee('This is a real shell as root on this server.')
            ->assertSee('Restart shell')
            ->assertSee('vendor/xterm/xterm.js')
            ->assertSee('vendor/xterm/addon-fit.js')
            ->assertSee('js/terminal.js')
            ->assertSee('data-start=')
            ->assertSee('/admin/terminal/start')
            ->assertSee('/admin/terminal/output')
            ->assertSee('/admin/terminal/input')
            ->assertSee('/admin/terminal/resize')
            ->assertSee('/admin/terminal/reset')
            ->assertDontSee('60 seconds');
    }

    public function test_user_cannot_open_or_use_the_terminal(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => HostingPackage::default()->id,
        ]);

        $this->actingAs($user)->get(route('admin.terminal.index'))->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.terminal.start'), ['cols' => 100, 'rows' => 30])->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.terminal.output'), ['offset' => 0])->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.terminal.input'), ['hex' => '61'])->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.terminal.resize'), ['cols' => 100, 'rows' => 30])->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.terminal.reset'))->assertForbidden();
    }

    public function test_admin_starts_the_terminal_shell(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('run')
                ->once()
                ->with('terminal:start', '120', '32')
                ->andReturn('');
        });

        $this->actingAs($admin)
            ->postJson(route('admin.terminal.start'), ['cols' => 120, 'rows' => 32])
            ->assertOk()
            ->assertExactJson(['ok' => true]);

        $this->assertTrue(ActivityLog::where('action', 'terminal.open')->exists());
    }

    public function test_the_terminal_size_is_checked(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('run');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($admin)
            ->postJson(route('admin.terminal.start'), ['cols' => 5, 'rows' => 1])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cols', 'rows']);
    }

    public function test_the_terminal_reads_new_output_bytes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $output = "hello\r\n";

        $this->mock(PanelHelper::class, function ($mock) use ($output) {
            $mock->shouldReceive('runRaw')
                ->once()
                ->with('terminal:output', '10')
                ->andReturn(base64_encode($output));
        });

        $this->actingAs($admin)
            ->postJson(route('admin.terminal.output'), ['offset' => 10])
            ->assertOk()
            ->assertExactJson([
                'ok' => true,
                'offset' => 10 + strlen($output),
                'data' => base64_encode($output),
            ]);
    }

    public function test_the_terminal_output_is_empty_when_nothing_is_new(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runRaw')
                ->once()
                ->with('terminal:output', '42')
                ->andReturn('');
        });

        $this->actingAs($admin)
            ->postJson(route('admin.terminal.output'), ['offset' => 42])
            ->assertOk()
            ->assertExactJson(['ok' => true, 'offset' => 42, 'data' => '']);
    }

    public function test_the_output_offset_must_be_valid(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('runRaw');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($admin)
            ->postJson(route('admin.terminal.output'), ['offset' => -5])
            ->assertStatus(422);
    }

    public function test_keys_are_sent_to_the_shell_as_hex_bytes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')
                ->once()
                ->with('1b 5b 41 0d', 'terminal:input')
                ->andReturn('');
        });

        $this->actingAs($admin)
            ->postJson(route('admin.terminal.input'), ['hex' => '1b 5b 41 0d'])
            ->assertOk()
            ->assertExactJson(['ok' => true]);
    }

    public function test_bad_key_bytes_are_refused(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('runInput');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($admin)
            ->postJson(route('admin.terminal.input'), ['hex' => '61; rm -rf /'])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->postJson(route('admin.terminal.input'), ['hex' => '6'])
            ->assertStatus(422);
    }

    public function test_the_terminal_resizes_the_shell(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('run')
                ->once()
                ->with('terminal:resize', '100', '30')
                ->andReturn('');
        });

        $this->actingAs($admin)
            ->postJson(route('admin.terminal.resize'), ['cols' => 100, 'rows' => 30])
            ->assertOk()
            ->assertExactJson(['ok' => true]);
    }

    public function test_admin_restarts_the_shell(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('run')
                ->once()
                ->with('terminal:reset')
                ->andReturn('');
        });

        $this->actingAs($admin)
            ->postJson(route('admin.terminal.reset'))
            ->assertOk()
            ->assertExactJson(['ok' => true]);

        $this->assertTrue(ActivityLog::where('action', 'terminal.reset')->exists());
    }

    public function test_a_helper_error_is_returned_to_the_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('run')
                ->once()
                ->andThrow(new RuntimeException('The terminal needs tmux. Run this command on the server: apt-get install -y tmux'));
        });

        $this->actingAs($admin)
            ->postJson(route('admin.terminal.start'), ['cols' => 120, 'rows' => 32])
            ->assertStatus(500)
            ->assertJson([
                'ok' => false,
                'error' => 'The terminal needs tmux. Run this command on the server: apt-get install -y tmux',
            ]);
    }
}
