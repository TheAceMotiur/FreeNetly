<?php

use App\Enums\ResourceStatus;
use App\Models\Alert;
use App\Models\DatabaseInstance;
use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\PanelEvent;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\BackupDrill;
use App\Services\BackupScheduler;
use App\Services\DnsZoneService;
use App\Services\DriftWatch;
use App\Services\HostTaskService;
use App\Services\MailWatch;
use App\Services\PanelEvents;
use App\Services\PanelMailer;
use App\Services\PatchStatus;
use App\Services\StackManager;
use App\Services\WebsiteBackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(StackManager::class)->install();

    $this->admin = User::factory()->admin()->create();
    $this->owner = User::factory()->create();
});

afterEach(function () {
    File::deleteDirectory(storage_path('app/private/test-ops-watch'));
    File::deleteDirectory(storage_path('app/private/backups/drill'));
    File::deleteDirectory(storage_path('app/private/mail/logs'));
});

function opsWatchDir(string $name): string
{
    $path = storage_path('app/private/test-ops-watch/'.$name);

    if (! is_dir($path)) {
        mkdir($path, 0755, true);
    }

    return $path;
}

it('alerts an administrator about a failed step, a waiting task and a full limit', function () {
    $owner = User::factory()->create(['max_websites' => 1]);
    $site = Website::factory()->create(['user_id' => $owner->id]);

    $task = HostTask::query()->create([
        'user_id' => $owner->id,
        'website_id' => $site->id,
        'kind' => 'dns',
        'label' => 'Reload the zone',
        'command' => 'rndc reload',
        'status' => 'pending',
    ]);

    $task->forceFill(['created_at' => now()->subHours(4)])->save();

    app(PanelEvents::class)->record('backup-drill', 'failed', 'The archive could not be opened.');

    $this->artisan('panel:watch')->assertSuccessful();

    $alert = Alert::query()->where('user_id', $this->admin->id)->where('kind', 'scheduled-failure')->first();

    expect($alert)->not->toBeNull()
        ->and($alert->message)->toContain('waited')
        ->and($alert->message)->toContain('backup-drill')
        ->and($alert->message)->toContain('limit');
});

it('shows a task that waits too long', function () {
    $site = Website::factory()->create(['user_id' => $this->owner->id]);
    $task = HostTask::query()->create([
        'user_id' => $this->owner->id,
        'website_id' => $site->id,
        'kind' => 'mail',
        'label' => 'Apply mail maps',
        'command' => 'postmap /etc/postfix/virtual_mailbox_maps',
        'status' => 'pending',
    ]);

    $task->forceFill(['created_at' => now()->subHours(5)])->save();

    expect(app(HostTaskService::class)->stale(1)->pluck('id')->all())->toContain($task->id);

    $this->actingAs($this->admin)
        ->get('/admin/host-tasks')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.stuck', 1)
            ->where('staleHours', 1)
            ->where('tasks.0.waitingHours', 5));
});

it('restores a backup in a drill and marks it checked', function () {
    $directory = opsWatchDir('drill-ok');
    file_put_contents($directory.'/index.php', '<?php echo "hello";');

    $site = Website::factory()->create([
        'user_id' => $this->owner->id,
        'document_root' => $directory,
    ]);

    $backup = app(WebsiteBackupService::class)->create($site, $this->owner);
    $result = app(BackupDrill::class)->run();

    $backup->refresh();

    expect($result['checked'])->toBe(1)
        ->and($result['failed'])->toBe(0)
        ->and($backup->check_status)->toBe('ok')
        ->and($backup->files)->toBe(1)
        ->and($backup->checked_at)->not->toBeNull();
});

it('marks a broken backup as failed and tells an administrator', function () {
    $directory = opsWatchDir('drill-broken');
    file_put_contents($directory.'/index.php', 'body');

    $site = Website::factory()->create([
        'user_id' => $this->owner->id,
        'document_root' => $directory,
    ]);

    $service = app(WebsiteBackupService::class);
    $backup = $service->create($site, $this->owner);
    file_put_contents($service->path($backup), 'this is not an archive');

    $result = app(BackupDrill::class)->run();

    expect($result['failed'])->toBe(1)
        ->and($backup->fresh()->check_status)->toBe('failed')
        ->and(Alert::query()->where('kind', 'backup-drill')->exists())->toBeTrue();
});

it('adds mail and database files to a scheduled backup', function () {
    $directory = opsWatchDir('parts');
    file_put_contents($directory.'/index.php', 'body');

    $site = Website::factory()->create([
        'user_id' => $this->owner->id,
        'document_root' => $directory,
        'backup_frequency' => 'daily',
        'backup_mail' => true,
        'backup_database' => true,
    ]);

    DatabaseInstance::factory()->create(['user_id' => $this->owner->id]);

    $result = app(BackupScheduler::class)->run();
    $task = HostTask::query()->where('kind', 'backup')->where('website_id', $site->id)->first();

    expect($result['made'])->toBe(1)
        ->and($task)->not->toBeNull()
        ->and($task->command)->toContain('tar -czf')
        ->and($task->command)->toContain('mysqldump')
        ->and(WebsiteBackup::query()->where('website_id', $site->id)->first()->manifest['mail'])->toBeTrue();
});

it('finds a zone file that no longer matches the panel', function () {
    $site = Website::factory()->create(['user_id' => $this->owner->id]);
    $dns = app(DnsZoneService::class);
    $zone = $dns->ensure($site);
    $dns->write($zone);

    expect(app(DriftWatch::class)->run()['drifted'])->toBe([]);

    $dns->record($zone, ['name' => 'shop', 'type' => 'A', 'content' => '203.0.113.9']);

    $result = app(DriftWatch::class)->run();

    expect($result['drifted'])->toHaveCount(1)
        ->and($result['drifted'][0])->toContain($site->domain)
        ->and(Alert::query()->where('user_id', $this->owner->id)->where('kind', 'drift')->exists())->toBeTrue();
});

it('stops a mailbox that is over its daily send limit', function () {
    $account = MailAccount::factory()->create([
        'user_id' => $this->owner->id,
        'daily_send_limit' => 2,
    ]);

    $logs = storage_path('app/private/mail/logs');
    File::ensureDirectoryExists($logs);

    $lines = [];

    for ($index = 1; $index <= 3; $index++) {
        $lines[] = now()->format('M j').' 10:0'.$index.':00 host postfix/smtp['.$index.']: ABC: to=<x@example.test>, from=<'.$account->email.'>';
    }

    file_put_contents($logs.'/'.$account->email.'.log', implode("\n", $lines)."\n");

    $result = app(MailWatch::class)->run(['available' => true, 'message' => '', 'count' => 0, 'items' => []]);

    expect($result['blocked'])->toContain($account->email)
        ->and($account->fresh()->send_blocked_at)->not->toBeNull()
        ->and($account->fresh()->status)->toBe(ResourceStatus::Suspended)
        ->and(HostTask::query()->where('kind', 'mail')->where('label', 'like', 'Stop sending%')->exists())->toBeTrue()
        ->and(Alert::query()->where('kind', 'mail-watch')->exists())->toBeTrue();
});

it('reports a mail queue that is over the limit', function () {
    config(['panel.mail.queue_alert' => 5]);

    $result = app(MailWatch::class)->run(['available' => true, 'message' => '9 messages', 'count' => 9, 'items' => []]);

    expect($result['depth'])->toBe(9)
        ->and($result['lines'][0])->toContain('queue holds 9');
});

it('shows the patch state of the host', function () {
    $patches = app(PatchStatus::class)->payload();

    expect($patches)->toHaveKeys(['available', 'rebootRequired', 'pending', 'security', 'kernel', 'unattended', 'checkedAt'])
        ->and($patches['available'])->toBe(PHP_OS_FAMILY === 'Linux');

    $this->actingAs($this->admin)
        ->get('/admin/health')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Health')
            ->where('patches.available', PHP_OS_FAMILY === 'Linux'));
});

it('keeps a panel note that did not go out', function () {
    Mail::shouldReceive('raw')->andThrow(new RuntimeException('The mail server is down'));

    $sent = app(PanelMailer::class)->send($this->owner, 'Welcome', 'Body text');

    Mail::clearResolvedInstances();

    $event = PanelEvent::query()->where('kind', 'mail')->where('status', 'failed')->first();

    expect($sent)->toBeFalse()
        ->and($event)->not->toBeNull()
        ->and($event->meta['to'])->toBe($this->owner->email)
        ->and($event->meta['body'])->toBe('Body text');
});

it('sends a failed panel note again', function () {
    $event = app(PanelEvents::class)->record('mail', 'failed', 'The mail server is down', [
        'to' => $this->owner->email,
        'subject' => 'Welcome',
        'body' => 'Body text',
        'tries' => 0,
    ]);

    $this->artisan('panel:mail-retry')->assertSuccessful();

    expect($event->fresh()->status)->toBe('ok')
        ->and(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('stores a setting when the drift check reads no zones', function () {
    $result = app(DriftWatch::class)->run();

    expect($result['checked'])->toBe(0)
        ->and(PanelEvent::query()->where('kind', 'drift')->where('status', 'ok')->exists())->toBeTrue();
});

it('tells an account when its server steps are only queued', function () {
    $site = Website::factory()->create(['user_id' => $this->owner->id]);

    HostTask::query()->create([
        'user_id' => $this->owner->id,
        'website_id' => $site->id,
        'kind' => 'dns',
        'label' => 'Reload the zone',
        'command' => 'rndc reload',
        'status' => 'pending',
    ]);

    $this->actingAs($this->owner)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('hostApply.enabled', false)
            ->where('hostApply.pending', 1));
});

it('ends one other session', function () {
    config(['session.driver' => 'database']);

    DB::table('sessions')->insert([
        'id' => 'other-session',
        'user_id' => $this->owner->id,
        'ip_address' => '10.0.0.2',
        'user_agent' => 'agent',
        'payload' => '',
        'last_activity' => time(),
    ]);

    $this->actingAs($this->owner)->delete('/account/sessions/other-session')->assertRedirect();

    expect(DB::table('sessions')->where('id', 'other-session')->exists())->toBeFalse();
});
