<?php

use App\Models\Alert;
use App\Models\CronJob;
use App\Models\CronRun;
use App\Models\HostTask;
use App\Models\SiteUptimeCheck;
use App\Models\User;
use App\Models\Website;
use App\Services\HostTaskService;
use App\Services\StackManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(StackManager::class)->install();

    $this->admin = User::factory()->admin()->create();
    $this->owner = User::factory()->create();
    $this->site = Website::factory()->create(['user_id' => $this->owner->id]);
});

afterEach(function () {
    File::deleteDirectory(storage_path('app/private/test-traffic-logs'));
    File::deleteDirectory(storage_path('app/private/preview'));
    File::deleteDirectory(storage_path('app/private/maintenance'));
});

it('shows the latest cron runs to the account holder', function () {
    $job = CronJob::query()->create([
        'user_id' => $this->owner->id,
        'website_id' => $this->site->id,
        'label' => 'Nightly',
        'schedule' => '0 3 * * *',
        'command' => '/usr/bin/php cron.php',
        'enabled' => true,
    ]);

    CronRun::query()->create([
        'cron_job_id' => $job->id,
        'started_at' => now()->subHour(),
        'finished_at' => now()->subHour(),
        'exit_code' => 2,
        'output' => 'Something broke',
        'created_at' => now(),
    ]);

    $this->actingAs($this->owner)
        ->get('/websites/'.$this->site->id.'/tools')
        ->assertInertia(fn (Assert $page) => $page
            ->component('websites/Tools')
            ->where('cron.0.runs.0.exitCode', 2)
            ->where('cron.0.runs.0.failed', true)
            ->where('cron.0.runs.0.output', 'Something broke'));
});

it('joins the lines of a host task into one shell line', function () {
    $task = app(HostTaskService::class)->queue($this->owner, 'test', 'Two steps', ['echo one', 'echo two']);

    expect($task->command)->toBe('echo one && echo two');
});

it('lets a reseller sign in as a client and come back', function () {
    $reseller = User::factory()->create(['role' => 'reseller']);
    $client = User::factory()->create(['parent_id' => $reseller->id]);

    $this->actingAs($reseller)
        ->post('/reseller/clients/'.$client->id.'/login')
        ->assertRedirect('/');

    expect(session('impersonator_id'))->toBe($reseller->id);
    $this->assertAuthenticatedAs($client->fresh());

    $this->post('/impersonate/stop')->assertRedirect('/reseller/clients');

    $this->assertAuthenticatedAs($reseller->fresh());
});

it('refuses a reseller sign-in for a client of another reseller', function () {
    $reseller = User::factory()->create(['role' => 'reseller']);
    $other = User::factory()->create(['role' => 'reseller']);
    $client = User::factory()->create(['parent_id' => $other->id]);

    $this->actingAs($reseller)
        ->post('/reseller/clients/'.$client->id.'/login')
        ->assertNotFound();

    $this->assertAuthenticatedAs($reseller->fresh());
});

it('makes a preview link before the DNS of the site points here', function () {
    config(['panel.preview.host' => 'panel.test']);

    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/preview', ['enabled' => true])
        ->assertSessionHas('success');

    $this->site->refresh();
    $task = HostTask::query()->where('website_id', $this->site->id)->where('kind', 'preview')->latest('id')->first();

    expect($this->site->preview_token)->not->toBeNull()
        ->and($task)->not->toBeNull()
        ->and($task->command)->toContain('apache2ctl configtest')
        ->and($task->command)->toContain('/etc/apache2/sites-enabled/freenetly-preview-');

    $this->actingAs($this->owner)
        ->get('/websites/'.$this->site->id.'/tools')
        ->assertInertia(fn (Assert $page) => $page
            ->component('websites/Tools')
            ->where('preview.url', 'http://'.$this->site->preview_token.'.panel.test'));

    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/preview', ['enabled' => false])
        ->assertSessionHas('success');

    expect($this->site->fresh()->preview_token)->toBeNull();
});

it('sends one monthly use note to each account', function () {
    $this->actingAs($this->owner);

    $this->artisan('panel:usage-digest')->assertSuccessful();

    $messages = Mail::mailer()->getSymfonyTransport()->messages();

    expect($messages)->not->toHaveCount(0)
        ->and($messages->first()->getOriginalMessage()->getTextBody())->toContain('Disk (MB)');
});

it('counts the busiest pages of the access log', function () {
    $directory = storage_path('app/private/test-traffic-logs');
    File::ensureDirectoryExists($directory);

    $line = fn (string $path, int $status): string => '203.0.113.9 - - [10/Dec/2026:10:00:00 +0000] "GET '.$path.' HTTP/1.1" '.$status.' 512 "https://search.example/" "Mozilla/5.0"';

    file_put_contents(
        $directory.'/'.$this->site->domain.'.access.log',
        implode("\n", [$line('/about', 200), $line('/about', 200), $line('/', 404)])."\n",
    );

    config(['panel.usage.access_logs' => $directory]);

    $this->actingAs($this->owner)
        ->get('/websites/'.$this->site->id.'/tools')
        ->assertInertia(fn (Assert $page) => $page
            ->component('websites/Tools')
            ->where('traffic.available', true)
            ->where('traffic.hits', 3)
            ->where('traffic.topPages.0.path', '/about')
            ->where('traffic.topPages.0.hits', 2)
            ->where('traffic.statuses.4xx', 1)
            ->where('traffic.referrers.0.host', 'search.example'));
});

it('checks a site and warns the owner when it does not answer', function () {
    $down = false;

    Http::fake(function () use (&$down) {
        return $down ? Http::response('', 500) : Http::response('ok', 200);
    });

    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/uptime')
        ->assertSessionHas('success');

    expect(SiteUptimeCheck::query()->where('website_id', $this->site->id)->value('ok'))->toBeTrue();

    $down = true;

    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/uptime')
        ->assertSessionHas('error');

    expect(Alert::query()->where('website_id', $this->site->id)->where('kind', 'uptime')->exists())->toBeTrue()
        ->and(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('closes a site with a maintenance page and opens it again', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/maintenance', [
            'enabled' => true,
            'note' => 'Back in ten minutes',
            'ips' => ['203.0.113.10'],
        ])
        ->assertSessionHas('success');

    $this->site->refresh();
    $rules = File::get(storage_path('app/private/maintenance/'.$this->site->domain.'.conf'));
    $page = File::get(storage_path('app/private/sites/'.$this->site->domain.'/errors/maintenance.html'));

    expect($this->site->maintenance_at)->not->toBeNull()
        ->and($rules)->toContain('[R=503,L]')
        ->and($rules)->toContain('acme-challenge')
        ->and($rules)->toContain('203\\.0\\.113\\.10')
        ->and($page)->toContain('Back in ten minutes');

    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/maintenance', ['enabled' => false])
        ->assertSessionHas('success');

    expect($this->site->fresh()->maintenance_at)->toBeNull();
});

it('shows a reseller how much disk it may sell', function () {
    $reseller = User::factory()->create(['role' => 'reseller', 'max_disk_mb' => 1000]);
    User::factory()->create(['parent_id' => $reseller->id, 'max_disk_mb' => 400]);

    $this->actingAs($reseller)
        ->get('/reseller/clients')
        ->assertInertia(fn (Assert $page) => $page
            ->component('reseller/Clients')
            ->where('pool.disk_mb.limit', 1000)
            ->where('pool.disk_mb.sold', 400));
});
