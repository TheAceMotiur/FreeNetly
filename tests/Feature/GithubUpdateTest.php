<?php

namespace Tests\Feature;

use App\Jobs\RunPanelTask;
use App\Models\PanelTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GithubUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const TAG_URL = 'https://github.com/TheAceMotiur/FreeNetly/archive/refs/tags/v99.0.0.tar.gz';

    private const BRANCH_URL = 'https://github.com/TheAceMotiur/FreeNetly/archive/refs/heads/main.tar.gz';

    public function test_the_update_page_shows_the_newest_github_release(): void
    {
        Http::fake([
            'api.github.com/*' => Http::response([
                'tag_name' => 'v99.0.0',
                'published_at' => '2026-12-01T10:00:00Z',
            ]),
        ]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('panel-update.index'))
            ->assertOk()
            ->assertSee('Update the panel')
            ->assertSee('v99.0.0')
            ->assertSee('TheAceMotiur/FreeNetly')
            ->assertSee('v99.0.0.tar.gz')
            ->assertSee('new version');
    }

    public function test_the_page_shows_the_branch_when_github_fails(): void
    {
        Http::fake([
            'api.github.com/*' => Http::response([], 500),
        ]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('panel-update.index'))
            ->assertOk()
            ->assertSee('HTTP 500')
            ->assertSee('main.tar.gz');
    }

    public function test_a_private_github_page_uses_the_api_and_the_token(): void
    {
        config(['panel.github_token' => 'test-token']);

        Http::fake([
            'api.github.com/*' => Http::response([
                'tag_name' => 'v99.0.0',
                'published_at' => '2026-12-01T10:00:00Z',
            ]),
        ]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('panel-update.index'))
            ->assertOk()
            ->assertSee('api.github.com/repos/TheAceMotiur/FreeNetly/tarball/v99.0.0')
            ->assertSee('api.github.com/repos/TheAceMotiur/FreeNetly/tarball/main');

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_an_api_download_is_queued(): void
    {
        Queue::fake();
        config(['panel.github_token' => 'test-token']);

        $url = 'https://api.github.com/repos/TheAceMotiur/FreeNetly/tarball/main';

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('panel-update.store'), ['source' => $url])
            ->assertRedirect();

        $task = PanelTask::where('type', 'panel-update')->first();

        $this->assertNotNull($task);
        $this->assertSame($url, $task->payload['source']);
        Queue::assertPushed(RunPanelTask::class);
    }

    public function test_a_github_update_is_queued(): void
    {
        Queue::fake();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('panel-update.store'), ['source' => self::TAG_URL])
            ->assertRedirect();

        $task = PanelTask::where('type', 'panel-update')->first();

        $this->assertNotNull($task);
        $this->assertSame(self::TAG_URL, $task->payload['source']);
        Queue::assertPushed(RunPanelTask::class);
    }

    public function test_a_download_from_another_site_is_refused(): void
    {
        Queue::fake();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('panel-update.index'))
            ->post(route('panel-update.store'), ['source' => 'https://example.com/panel.tar.gz'])
            ->assertSessionHas('error');

        $this->assertSame(0, PanelTask::where('type', 'panel-update')->count());
        Queue::assertNothingPushed();
    }

    public function test_another_repository_is_refused(): void
    {
        Queue::fake();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('panel-update.index'))
            ->post(route('panel-update.store'), [
                'source' => 'https://github.com/someone/other/archive/refs/heads/main.tar.gz',
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, PanelTask::where('type', 'panel-update')->count());
    }

    public function test_the_plain_button_uses_the_branch_when_no_folder_is_set(): void
    {
        Queue::fake();
        config(['panel.update_source' => '']);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('panel-update.store'))
            ->assertRedirect();

        $task = PanelTask::where('type', 'panel-update')->first();

        $this->assertNotNull($task);
        $this->assertSame(self::BRANCH_URL, $task->payload['source']);
    }
}
