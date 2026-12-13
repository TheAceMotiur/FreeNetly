<?php

namespace Tests\Feature;

use App\Jobs\RunPanelTask;
use App\Models\Backup;
use App\Models\PanelTask;
use App\Models\User;
use App\Services\BackupService;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class ImprovementFiveTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_a_new_full_backup_holds_the_server_data(): void
    {
        $dir = storage_path('app/test-backups');
        @mkdir($dir, 0750, true);
        config(['panel.backup_dir' => $dir]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('backup:create')
            ->andReturn("system=1\nfull-20261213-200000.tar.gz");
        $this->app->instance(PanelHelper::class, $helper);

        $path = $dir.'/full-20261213-200000.tar.gz';
        file_put_contents($path, 'x');

        try {
            $backup = app(BackupService::class)->createFull();
        } finally {
            @unlink($path);
        }

        $this->assertTrue($backup->hasServerData());
    }

    public function test_the_server_restore_calls_the_helper_with_server(): void
    {
        $backup = Backup::create([
            'filename' => 'full-20261213-200000.tar.gz',
            'kind' => 'full',
            'size' => 10,
            'has_system' => true,
        ]);

        $service = Mockery::mock(BackupService::class);
        $service->shouldReceive('restoreServer')->once()->with(Mockery::on(
            fn ($item) => $item->id === $backup->id,
        ));
        $this->app->instance(BackupService::class, $service);

        $this->actingAs($this->admin())
            ->post(route('admin.backups.restore-server', $backup))
            ->assertSessionHas('status');
    }

    public function test_the_preview_page_shows_the_server_data(): void
    {
        $backup = Backup::create([
            'filename' => 'full-20261213-200000.tar.gz',
            'kind' => 'full',
            'size' => 10,
            'has_system' => true,
        ]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('backup:list', $backup->filename)
            ->andReturn('{"ok": true, "entries": 30, "files": 20, "system": true, "domains": ["example.com"], "databases": ["shop"]}');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($this->admin())
            ->get(route('admin.backups.preview', $backup))
            ->assertOk()
            ->assertSee('mail, DNS, Apache, cron and the panel database');
    }

    public function test_the_tasks_page_lists_a_failed_job(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => 'abc-123',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\RunPanelTask']),
            'exception' => "MaxAttemptsExceededException: too many times\n#0 /var/www/x",
            'failed_at' => now(),
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.tasks.index'))
            ->assertOk()
            ->assertSee('App\\Jobs\\RunPanelTask')
            ->assertSee('too many times');
    }

    public function test_a_failed_task_runs_again(): void
    {
        Queue::fake();

        $task = PanelTask::create([
            'type' => 'wordpress',
            'status' => PanelTask::STATUS_FAILED,
            'message' => 'The download failed.',
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.tasks.retry', $task))
            ->assertSessionHas('status');

        $this->assertSame(PanelTask::STATUS_QUEUED, $task->fresh()->status);
        Queue::assertPushed(RunPanelTask::class);
    }

    public function test_a_done_task_cannot_run_again(): void
    {
        $task = PanelTask::create([
            'type' => 'wordpress',
            'status' => PanelTask::STATUS_OK,
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.tasks.retry', $task))
            ->assertSessionHas('error');

        $this->assertSame(PanelTask::STATUS_OK, $task->fresh()->status);
    }

    public function test_a_failed_job_can_be_removed(): void
    {
        $uuid = (string) Str::uuid();

        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'boom',
            'failed_at' => now(),
        ]);

        $id = (int) DB::table('failed_jobs')->where('uuid', $uuid)->value('id');

        $this->actingAs($this->admin())
            ->delete(route('admin.tasks.forget-job', $id))
            ->assertSessionHas('status');

        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_the_alert_says_when_a_task_failed(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => 'abc-123',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'boom',
            'failed_at' => now(),
        ]);

        PanelTask::create(['type' => 'wordpress', 'status' => PanelTask::STATUS_FAILED, 'message' => 'boom']);

        $this->artisan('panel:alerts', ['--no-mail' => true])->assertSuccessful();

        $cached = (array) cache('panel.alerts');
        $text = collect($cached['items'] ?? [])->pluck('text')->implode(' ');

        $this->assertStringContainsString('1 slow task(s) failed', $text);
        $this->assertStringContainsString('1 panel task(s) failed in the last day', $text);
    }
}
