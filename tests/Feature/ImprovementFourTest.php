<?php

namespace Tests\Feature;

use App\Jobs\RunPanelTask;
use App\Models\Backup;
use App\Models\BackupSchedule;
use App\Models\PanelTask;
use App\Models\User;
use App\Services\BackupService;
use App\Services\ManagedDatabases;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class ImprovementFourTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_rollback_is_queued(): void
    {
        Queue::fake();

        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('panel-update.rollback'), ['release' => 'panel-before-update-20261213-101010.tar.gz'])
            ->assertRedirect();

        $this->assertDatabaseHas('panel_tasks', ['type' => 'panel-rollback']);
        Queue::assertPushed(RunPanelTask::class);
    }

    public function test_a_bad_release_name_is_refused(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('panel-update.index'))
            ->post(route('panel-update.rollback'), ['release' => '../../etc/passwd'])
            ->assertSessionHasErrors('release');
    }

    public function test_the_rollback_task_calls_the_helper(): void
    {
        $task = PanelTask::create([
            'type' => 'panel-rollback',
            'status' => PanelTask::STATUS_QUEUED,
            'payload' => ['release' => 'panel-before-update-20261213-101010.tar.gz'],
        ]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runLong')->once()
            ->with('panel:rollback', 'panel-before-update-20261213-101010.tar.gz')
            ->andReturn('The panel is back.');
        $this->app->instance(PanelHelper::class, $helper);

        (new RunPanelTask($task->id))->handle($helper, app(ManagedDatabases::class));

        $this->assertSame(PanelTask::STATUS_OK, $task->fresh()->status);
    }

    public function test_the_backup_plan_is_saved(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.backups.schedule'), [
                'enabled' => '1',
                'frequency' => 'weekly',
                'hour' => 4,
                'minute' => 15,
                'keep_days' => 30,
            ])
            ->assertSessionHas('status');

        $schedule = BackupSchedule::current();

        $this->assertTrue($schedule->enabled);
        $this->assertSame('weekly', $schedule->frequency);
        $this->assertSame(4, $schedule->hour);
        $this->assertSame(15, $schedule->minute);
        $this->assertSame(30, $schedule->keep_days);
    }

    public function test_the_plan_runs_the_backup_when_it_is_due(): void
    {
        $schedule = BackupSchedule::current();
        $schedule->update([
            'enabled' => true,
            'last_run_at' => now()->subDays(2),
            'drill_at' => now(),
        ]);

        $backups = Mockery::mock(BackupService::class);
        $backups->shouldReceive('createFull')->once()->andReturn(Backup::create([
            'filename' => 'full-20261213-023000.tar.gz',
            'kind' => 'full',
            'size' => 10,
        ]));
        $backups->shouldReceive('prune')->once()->andReturn(0);
        $this->app->instance(BackupService::class, $backups);

        $this->artisan('panel:backup-schedule')->assertSuccessful();

        $this->assertSame('ok', $schedule->fresh()->last_status);
    }

    public function test_the_plan_does_nothing_when_it_is_off(): void
    {
        BackupSchedule::current()->update(['enabled' => false]);

        $backups = Mockery::mock(BackupService::class);
        $backups->shouldNotReceive('createFull');
        $this->app->instance(BackupService::class, $backups);

        $this->artisan('panel:backup-schedule')->assertSuccessful();

        $this->assertNull(BackupSchedule::current()->last_run_at);
    }

    public function test_the_restore_test_says_when_no_backup_exists(): void
    {
        $this->artisan('panel:restore-drill')->assertFailed();

        $drill = (array) Cache::get('panel.restore_drill');

        $this->assertFalse($drill['ok'] ?? true);
    }

    public function test_the_restore_test_counts_the_tables(): void
    {
        $backup = Backup::create([
            'filename' => 'full-20261213-023000.tar.gz',
            'kind' => 'full',
            'size' => 10,
        ]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runLong')->once()->with('backup:drill', $backup->filename)
            ->andReturn('{"ok": true, "databases": 1, "tables": 12, "seconds": 2, "bytes": 10}');
        $this->app->instance(PanelHelper::class, $helper);

        $this->artisan('panel:restore-drill')->assertSuccessful();

        $drill = (array) Cache::get('panel.restore_drill');

        $this->assertTrue($drill['ok']);
        $this->assertStringContainsString('12 table(s)', $drill['text']);
    }
}
