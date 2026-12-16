<?php

namespace Tests\Feature;

use App\Jobs\RunPanelTask;
use App\Models\PanelTask;
use App\Models\User;
use App\Services\PackageCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PackageTest extends TestCase
{
    use RefreshDatabase;

    private string $catalogFile = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalogFile = (string) tempnam(sys_get_temp_dir(), 'catalog');
        file_put_contents($this->catalogFile, "git|Version control\nfail2ban|Bans bad logins\n");
        config(['panel.package_catalog' => $this->catalogFile]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->catalogFile)) {
            unlink($this->catalogFile);
        }

        parent::tearDown();
    }

    public function test_it_reads_the_catalog_file(): void
    {
        $catalog = app(PackageCatalog::class);

        $this->assertSame([
            'git' => 'Version control',
            'fail2ban' => 'Bans bad logins',
        ], $catalog->all());
        $this->assertTrue($catalog->isAllowed('git'));
        $this->assertFalse($catalog->isAllowed('nginx'));
    }

    public function test_an_admin_can_open_the_packages_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/packages')
            ->assertOk()
            ->assertSee('System updates')
            ->assertSee('Available software')
            ->assertSee('fail2ban');
    }

    public function test_an_operator_cannot_open_the_packages_page(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get('/packages')->assertForbidden();
    }

    public function test_a_package_outside_the_catalog_is_ignored(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from('/packages')
            ->post('/packages/install', ['packages' => ['nginx']])
            ->assertRedirect('/packages')
            ->assertSessionHas('error');

        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_an_admin_can_queue_the_php_versions_setup(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('packages.php-setup'))
            ->assertRedirect(route('packages.index'))
            ->assertSessionHas('status');

        $task = PanelTask::where('type', 'php-setup')->firstOrFail();

        $this->assertSame(PanelTask::STATUS_QUEUED, $task->status);
        Queue::assertPushed(RunPanelTask::class, fn (RunPanelTask $job) => $job->taskId === $task->id);
        $this->assertDatabaseHas('activity_logs', ['action' => 'package.php-setup']);
    }

    public function test_an_operator_cannot_queue_the_php_versions_setup(): void
    {
        Queue::fake();
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->post(route('packages.php-setup'))->assertForbidden();

        $this->assertDatabaseCount('panel_tasks', 0);
    }

    public function test_a_bad_timezone_name_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from('/services')
            ->post('/services/timezone', ['timezone' => 'bad zone'])
            ->assertSessionHasErrors('timezone');
    }
}
