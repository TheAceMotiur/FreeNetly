<?php

use App\Models\ActivityLog;
use App\Models\CronJob;
use App\Models\CronRun;
use App\Models\MailAccount;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountLimits;
use App\Services\CronJobService;
use App\Services\MailOps;
use App\Services\MailProvisioner;
use App\Services\MailWatch;
use App\Services\PanelMailer;
use App\Services\StackManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(StackManager::class)->install();

    $this->admin = User::factory()->admin()->create();
    $this->owner = User::factory()->create();
});

afterEach(function () {
    File::deleteDirectory(storage_path('app/private/test-cron-home'));
    File::deleteDirectory(storage_path('app/private/mail/logs'));
});

it('lets an administrator turn off two-factor sign-in for an account', function () {
    $this->owner->forceFill([
        'two_factor_secret' => 'secret',
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->actingAs($this->admin)
        ->get('/admin/users/'.$this->owner->id)
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/UserDetail')
            ->where('twoFactor', true));

    $this->actingAs($this->admin)
        ->post('/admin/users/'.$this->owner->id.'/two-factor')
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($this->owner->fresh()->two_factor_secret)->toBeNull()
        ->and($this->owner->fresh()->two_factor_confirmed_at)->toBeNull()
        ->and(ActivityLog::query()->where('action', 'user.two-factor-reset')->exists())->toBeTrue();
});

it('does nothing when the account has no two-factor sign-in', function () {
    $this->actingAs($this->admin)
        ->post('/admin/users/'.$this->owner->id.'/two-factor')
        ->assertRedirect()
        ->assertSessionHas('info');
});

it('stores the cron runs the host wrote', function () {
    $home = storage_path('app/private/test-cron-home');
    config(['panel.cron.home' => $home]);

    $site = Website::factory()->create(['user_id' => $this->owner->id]);
    $job = CronJob::query()->create([
        'user_id' => $this->owner->id,
        'website_id' => $site->id,
        'label' => 'Nightly',
        'schedule' => '0 3 * * *',
        'command' => '/usr/bin/php cron.php',
        'enabled' => true,
    ]);

    $cron = app(CronJobService::class);
    $directory = $cron->resultsDirectory($this->owner);

    File::ensureDirectoryExists($directory);
    file_put_contents($cron->outputPath($this->owner, $job->id), "Some output\nLast line\n");
    file_put_contents($cron->resultsPath($this->owner), $job->id.' '.now()->subMinutes(5)->timestamp." 1\n");

    $this->artisan('panel:cron-collect')->assertSuccessful();

    $run = CronRun::query()->where('cron_job_id', $job->id)->first();

    expect($run)->not->toBeNull()
        ->and($run->exit_code)->toBe(1)
        ->and($run->output)->toContain('Last line')
        ->and($job->fresh()->last_run_at)->not->toBeNull()
        ->and(file_get_contents($cron->resultsPath($this->owner)))->toBe('')
        ->and(is_file($cron->outputPath($this->owner, $job->id)))->toBeFalse();
});

it('warns a mailbox near its quota and only once a week', function () {
    $account = MailAccount::factory()->create([
        'user_id' => $this->owner->id,
        'quota_mb' => 1,
    ]);

    $path = storage_path('app/private/mail/'.$this->owner->username.'/'.$account->email);
    File::ensureDirectoryExists($path);
    file_put_contents($path.'/inbox.eml', str_repeat('x', 1000 * 1024));

    $watch = app(MailWatch::class);
    $queue = ['available' => true, 'message' => '', 'count' => 0, 'items' => []];

    $result = $watch->run($queue);

    expect($result['warned'])->toContain($account->email)
        ->and($account->fresh()->quota_warned_at)->not->toBeNull()
        ->and(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);

    $again = $watch->run($queue);

    expect($again['warned'])->toBe([])
        ->and(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('stores a forward-only alias without a mailbox or a mailbox slot', function () {
    $this->actingAs($this->owner)
        ->post('/mail', [
            'email' => 'sales@forward.test',
            'quota_mb' => 1024,
            'forward_to' => 'inbox@forward.test',
            'forwarder' => true,
            'status' => 'active',
        ])
        ->assertRedirect();

    $account = MailAccount::query()->where('email', 'sales@forward.test')->first();

    expect($account)->not->toBeNull()
        ->and($account->forwarder)->toBeTrue()
        ->and(app(AccountLimits::class)->used($this->owner->fresh(), 'mailboxes'))->toBe(0);

    $lines = app(MailProvisioner::class)->lines($this->owner->fresh());

    expect($lines['virtual'])->toContain('sales@forward.test inbox@forward.test')
        ->and($lines['dovecot'])->not->toContain('sales@forward.test');
});

it('refuses a forward-only alias without an address to send mail to', function () {
    $this->actingAs($this->owner)
        ->post('/mail', [
            'email' => 'sales@forward.test',
            'quota_mb' => 1024,
            'forwarder' => true,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('forward_to');
});

it('puts a mailbox quota note on the queue', function () {
    $account = MailAccount::factory()->create([
        'user_id' => $this->owner->id,
        'quota_mb' => 1,
    ]);

    $path = storage_path('app/private/mail/'.$this->owner->username.'/'.$account->email);
    File::ensureDirectoryExists($path);
    file_put_contents($path.'/inbox.eml', str_repeat('x', 1000 * 1024));

    $warned = app(MailOps::class)->warn($account);

    expect($warned)->toBeTrue()
        ->and(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1)
        ->and(app(PanelMailer::class))->toBeInstanceOf(PanelMailer::class);
});
