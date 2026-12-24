<?php

namespace Tests\Feature;

use App\Jobs\RunPanelTask;
use App\Models\PanelSetting;
use App\Models\PanelTask;
use App\Models\User;
use App\Services\UpdateSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class UpdateSourceTest extends TestCase
{
    use RefreshDatabase;

    private const TAG_URL = 'https://github.com/TheAceMotiur/FreeNetly/archive/refs/tags/v99.0.0.tar.gz';

    private const BETA_URL = 'https://github.com/TheAceMotiur/FreeNetly/archive/refs/tags/v100.0.0-beta.1.tar.gz';

    /**
     * @return list<array<string, mixed>>
     */
    private function releases(): array
    {
        return [
            ['tag_name' => 'v1.50.0', 'published_at' => '2026-11-01T10:00:00Z'],
            ['tag_name' => 'v99.0.0', 'published_at' => '2026-12-01T10:00:00Z'],
            ['tag_name' => 'v100.0.0-beta.1', 'published_at' => '2026-12-10T10:00:00Z', 'prerelease' => true],
            ['tag_name' => 'v98.0.0-beta.1', 'published_at' => '2026-11-20T10:00:00Z', 'prerelease' => true],
        ];
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_the_update_page_shows_the_newest_release_of_each_type(): void
    {
        Http::fake([
            'api.github.com/*' => Http::response($this->releases()),
        ]);

        $this->actingAs($this->admin())
            ->get(route('panel-update.index'))
            ->assertOk()
            ->assertSee('Update the panel')
            ->assertSee('Stable')
            ->assertSee('Beta')
            ->assertDontSee('Alpha')
            ->assertSee('v99.0.0')
            ->assertSee('v100.0.0-beta.1')
            ->assertSee('new version available')
            ->assertSee('Update to stable release v99.0.0')
            ->assertSee('Check for updates')
            ->assertSee(self::TAG_URL)
            ->assertDontSee('Update source')
            ->assertDontSee('Update to the newest files')
            ->assertDontSee('Update from the local folder');
    }

    public function test_the_page_shows_up_to_date_when_no_newer_release_exists(): void
    {
        Http::fake([
            'api.github.com/*' => Http::response([
                ['tag_name' => 'v1.50.0', 'published_at' => '2026-11-01T10:00:00Z'],
            ]),
        ]);

        $this->actingAs($this->admin())
            ->get(route('panel-update.index'))
            ->assertOk()
            ->assertSee('up to date')
            ->assertDontSee('new version available')
            ->assertDontSee('Update to stable release');
    }

    public function test_the_admin_can_choose_beta_as_the_release_type(): void
    {
        Http::fake([
            'api.github.com/*' => Http::response($this->releases()),
        ]);

        $this->actingAs($this->admin())
            ->post(route('panel-update.channel'), ['channel' => 'beta'])
            ->assertRedirect()
            ->assertSessionHas('status', 'The panel updates from beta releases.');

        $this->assertSame('beta', app(UpdateSource::class)->channel());

        $this->actingAs($this->admin())
            ->get(route('panel-update.index'))
            ->assertOk()
            ->assertSee('Update to beta release v100.0.0-beta.1')
            ->assertSee(self::BETA_URL);
    }

    public function test_an_unknown_or_alpha_type_is_refused(): void
    {
        $this->actingAs($this->admin())
            ->from(route('panel-update.index'))
            ->post(route('panel-update.channel'), ['channel' => 'alpha'])
            ->assertSessionHasErrors('channel');

        $this->actingAs($this->admin())
            ->from(route('panel-update.index'))
            ->post(route('panel-update.channel'), ['channel' => 'nightly'])
            ->assertSessionHasErrors('channel');

        $this->assertSame('stable', app(UpdateSource::class)->channel());
    }

    public function test_an_update_to_the_chosen_type_queues_the_newest_release_archive(): void
    {
        Queue::fake();

        Http::fake([
            'api.github.com/*' => Http::response($this->releases()),
        ]);

        $this->actingAs($this->admin())
            ->post(route('panel-update.store'), ['channel' => 'beta'])
            ->assertRedirect();

        $task = PanelTask::where('type', 'panel-update')->first();

        $this->assertNotNull($task);
        $this->assertSame(self::BETA_URL, $task->payload['source']);
        $this->assertSame('beta', app(UpdateSource::class)->channel());
        Queue::assertPushed(RunPanelTask::class);
    }

    public function test_an_update_to_a_type_without_a_release_is_refused(): void
    {
        Queue::fake();

        Http::fake([
            'api.github.com/*' => Http::response([
                ['tag_name' => 'v99.0.0', 'published_at' => '2026-12-01T10:00:00Z'],
            ]),
        ]);

        $this->actingAs($this->admin())
            ->from(route('panel-update.index'))
            ->post(route('panel-update.store'), ['channel' => 'beta'])
            ->assertSessionHas('error', 'There is no beta release yet. Try again later.');

        $this->assertSame(0, PanelTask::where('type', 'panel-update')->count());
        Queue::assertNothingPushed();
    }

    public function test_a_tag_with_no_test_mark_is_stable_and_any_test_mark_is_beta(): void
    {
        $source = app(UpdateSource::class);

        $this->assertSame('stable', $source->channelOf(['tag_name' => 'v1.51.0', 'name' => 'Release 1.51.0']));
        $this->assertSame('beta', $source->channelOf(['tag_name' => 'v1.51.0-beta.1']));
        $this->assertSame('beta', $source->channelOf(['tag_name' => 'v1.51.0-rc1']));
        $this->assertSame('beta', $source->channelOf(['tag_name' => 'v1.51.0', 'prerelease' => true]));
        $this->assertSame('beta', $source->channelOf(['tag_name' => 'v1.51.0-alpha.2', 'prerelease' => true]));
    }

    public function test_a_saved_alpha_type_falls_back_to_stable(): void
    {
        PanelSetting::put(UpdateSource::CHANNEL_SETTING, 'alpha');

        $this->assertSame('stable', app(UpdateSource::class)->channel());
    }

    public function test_the_page_shows_the_error_when_the_source_fails(): void
    {
        Http::fake([
            'api.github.com/*' => Http::response([], 500),
        ]);

        $this->actingAs($this->admin())
            ->get(route('panel-update.index'))
            ->assertOk()
            ->assertSee('HTTP 500')
            ->assertSee('Check for updates')
            ->assertDontSee('main.tar.gz');
    }

    public function test_a_private_source_uses_the_api_and_the_token(): void
    {
        config(['panel.token' => 'test-token']);

        Http::fake([
            'api.github.com/*' => Http::response([
                ['tag_name' => 'v99.0.0', 'published_at' => '2026-12-01T10:00:00Z'],
            ]),
        ]);

        $this->actingAs($this->admin())
            ->get(route('panel-update.index'))
            ->assertOk()
            ->assertSee('api.github.com/repos/TheAceMotiur/FreeNetly/tarball/v99.0.0');

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-token')
            && str_contains($request->url(), '/releases'));
    }

    public function test_an_api_download_is_queued(): void
    {
        Queue::fake();
        config(['panel.token' => 'test-token']);

        $url = 'https://api.github.com/repos/TheAceMotiur/FreeNetly/tarball/main';

        $this->actingAs($this->admin())
            ->post(route('panel-update.store'), ['source' => $url])
            ->assertRedirect();

        $task = PanelTask::where('type', 'panel-update')->first();

        $this->assertNotNull($task);
        $this->assertSame($url, $task->payload['source']);
        Queue::assertPushed(RunPanelTask::class);
    }

    public function test_a_source_update_is_queued(): void
    {
        Queue::fake();

        $this->actingAs($this->admin())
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

        $this->actingAs($this->admin())
            ->from(route('panel-update.index'))
            ->post(route('panel-update.store'), ['source' => 'https://example.com/panel.tar.gz'])
            ->assertSessionHas('error');

        $this->assertSame(0, PanelTask::where('type', 'panel-update')->count());
        Queue::assertNothingPushed();
    }

    public function test_another_repository_is_refused(): void
    {
        Queue::fake();

        $this->actingAs($this->admin())
            ->from(route('panel-update.index'))
            ->post(route('panel-update.store'), [
                'source' => 'https://github.com/someone/other/archive/refs/heads/main.tar.gz',
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, PanelTask::where('type', 'panel-update')->count());
    }

    public function test_a_plain_update_without_a_source_or_type_is_refused(): void
    {
        Queue::fake();
        config(['panel.update_source' => '']);

        $this->actingAs($this->admin())
            ->from(route('panel-update.index'))
            ->post(route('panel-update.store'))
            ->assertSessionHas('error', 'Choose a release type on the update page, then run the update.');

        $this->assertSame(0, PanelTask::where('type', 'panel-update')->count());
        Queue::assertNothingPushed();
    }
}
