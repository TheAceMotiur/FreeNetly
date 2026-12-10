<?php

use App\Models\AccountTransfer;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\MailMigration;
use App\Models\Plan;
use App\Models\Server;
use App\Models\User;
use App\Models\Website;
use App\Services\HostTaskService;
use App\Services\MailProvisioner;
use App\Services\StackManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PharData;

beforeEach(function () {
    app(StackManager::class)->install();

    $this->domain = 'follow-up-'.fake()->unique()->numerify('####').'.test';
});

afterEach(function () {
    File::deleteDirectory(storage_path('app/private/limits'));
    File::deleteDirectory(storage_path('app/private/imports'));
    File::deleteDirectory(storage_path('app/private/mail'));
    File::deleteDirectory(storage_path('app/private/transfers'));
    File::deleteDirectory(storage_path('app/private/test-follow-up'));
});

it('stops a host task after its try limit and tells the owner once', function () {
    config(['panel.notifications.mail' => true]);

    $owner = User::factory()->create();
    $task = HostTask::query()->create([
        'user_id' => $owner->id,
        'kind' => 'other',
        'label' => 'A step that cannot work',
        'command' => 'true',
        'status' => 'pending',
        'attempts' => 5,
    ]);

    $service = app(HostTaskService::class);
    $failed = $service->run($task);

    expect($failed->status)->toBe('failed')
        ->and($failed->notified_at)->not->toBeNull()
        ->and($failed->output)->toContain('limit of 5 tries');

    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);

    $service->recordFailure($failed, 'Again');

    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('puts a failed task back with a new try count', function () {
    $task = HostTask::query()->create([
        'kind' => 'other',
        'label' => 'Old step',
        'command' => 'true',
        'status' => 'failed',
        'attempts' => 5,
        'output' => 'It broke.',
    ]);

    $fresh = app(HostTaskService::class)->retry($task);

    expect($fresh->status)->toBe('pending')
        ->and($fresh->attempts)->toBe(0)
        ->and($fresh->output)->toBeNull();
});

it('shows the open steps on the account page', function () {
    $owner = User::factory()->create();

    HostTask::query()->create([
        'user_id' => $owner->id,
        'kind' => 'other',
        'label' => 'Broken step',
        'command' => 'true',
        'status' => 'failed',
        'output' => 'No root here.',
        'attempts' => 1,
    ]);

    $this->actingAs($owner)
        ->get('/account')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('account/Index')
            ->where('hostTasks.0.label', 'Broken step'));
});

it('opens one client with its use and sites', function () {
    $reseller = User::factory()->create(['role' => 'reseller', 'max_accounts' => 3]);
    $client = User::factory()->create(['parent_id' => $reseller->id]);
    Website::factory()->create(['domain' => 'kid.'.$this->domain, 'user_id' => $client->id]);

    $this->actingAs($reseller)
        ->get('/reseller/clients/'.$client->id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reseller/ClientShow')
            ->where('client.id', $client->id)
            ->has('sites', 1)
            ->has('limits.websites'));
});

it('lets a reseller move its client to a smaller plan', function () {
    $big = Plan::factory()->create(['name' => 'Big one', 'max_websites' => 10, 'max_disk_mb' => 5000]);
    $small = Plan::factory()->create(['name' => 'Small one', 'max_websites' => 1, 'max_disk_mb' => 500]);
    $reseller = User::factory()->create(['role' => 'reseller', 'plan_id' => $big->id, 'max_accounts' => 3]);
    $client = User::factory()->create(['parent_id' => $reseller->id, 'plan_id' => $big->id]);

    $this->actingAs($reseller)
        ->post('/reseller/clients/'.$client->id.'/plan', ['plan_id' => $small->id])
        ->assertSessionHasNoErrors();

    expect($client->fresh()->plan_id)->toBe($small->id);
});

it('stops a reseller from selling more disk than it owns', function () {
    $plan = Plan::factory()->create([
        'name' => 'Half of the disk',
        'max_websites' => 1,
        'max_databases' => 1,
        'max_mailboxes' => 1,
        'max_ftp_accounts' => 1,
        'max_disk_mb' => 600,
    ]);

    $reseller = User::factory()->create([
        'role' => 'reseller',
        'max_accounts' => 5,
        'max_websites' => 5,
        'max_databases' => 5,
        'max_mailboxes' => 5,
        'max_ftp_accounts' => 5,
        'max_disk_mb' => 1000,
    ]);

    User::factory()->create(['parent_id' => $reseller->id, 'plan_id' => $plan->id]);

    $this->actingAs($reseller)
        ->post('/reseller/clients', [
            'name' => 'Second one',
            'email' => 'second-'.$this->domain.'@example.com',
            'password' => 'Client-pass-1',
            'plan_id' => $plan->id,
        ])
        ->assertSessionHasErrors('plan_id');

    expect(User::query()->where('email', 'second-'.$this->domain.'@example.com')->exists())->toBeFalse();
});

it('opens the admin wordpress and transfers pages', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/wordpress')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/WordPress'));

    $this->actingAs($admin)
        ->get('/admin/transfers')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Transfers')
            ->has('servers')
            ->has('parts'));
});

it('shows the steps of a move and changes nothing', function () {
    $admin = User::factory()->admin()->create();
    $account = User::factory()->create();
    $target = Server::factory()->create(['hostname' => 'new-'.$this->domain]);
    Website::factory()->create([
        'domain' => 'move.'.$this->domain,
        'user_id' => $account->id,
        'document_root' => '/var/www/move.'.$this->domain.'/public_html',
    ]);

    $this->actingAs($admin)
        ->post('/admin/users/'.$account->id.'/transfer', [
            'server_id' => $target->id,
            'parts' => ['files'],
            'mode' => 'live',
            'dry_run' => true,
        ])
        ->assertSessionHas('dryRun');

    expect(AccountTransfer::query()->count())->toBe(0)
        ->and(HostTask::query()->where('kind', 'transfer')->count())->toBe(0);
});

it('does not finish a move while a part is missing', function () {
    $admin = User::factory()->admin()->create();
    $account = User::factory()->create();
    $target = Server::factory()->create(['hostname' => 'next-'.$this->domain]);

    $transfer = AccountTransfer::query()->create([
        'user_id' => $account->id,
        'from_server_id' => null,
        'to_server_id' => $target->id,
        'mode' => 'live',
        'parts' => ['files'],
        'manifest' => [
            'domains' => ['gone.'.$this->domain],
            'databases' => [],
            'mailboxes' => [],
        ],
        'status' => 'queued',
    ]);

    $this->actingAs($admin)
        ->post('/admin/transfers/'.$transfer->id.'/verify')
        ->assertSessionHas('error');

    $this->actingAs($admin)
        ->post('/admin/transfers/'.$transfer->id.'/complete')
        ->assertSessionHas('error');

    expect($transfer->fresh()->status)->toBe('queued');
});

it('shows a mail copy step with the passwords hidden', function () {
    $owner = User::factory()->create(['username' => 'copier']);
    $mailbox = MailAccount::query()->create([
        'user_id' => $owner->id,
        'email' => 'copier@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 500,
        'password' => 'Strong-pass1',
        'status' => 'active',
    ]);

    $this->actingAs($owner)
        ->post('/mail/'.$mailbox->id.'/migrate', [
            'source_host' => 'mail.old.test',
            'source_port' => '993',
            'source_user' => 'me@old.test',
            'source_password' => 'old-secret',
            'dry_run' => true,
        ])
        ->assertSessionHas('dryRun');

    $lines = session('dryRun');

    expect(MailMigration::query()->count())->toBe(0)
        ->and($lines[0])->toContain('***')
        ->and($lines[0])->not->toContain('old-secret');
});

it('checks an archive and imports nothing', function () {
    $root = storage_path('app/private/test-follow-up');
    File::ensureDirectoryExists($root.'/homedir/'.$this->domain.'/public_html');
    file_put_contents($root.'/homedir/'.$this->domain.'/public_html/index.php', '<?php');
    File::ensureDirectoryExists($root.'/mysql');
    file_put_contents($root.'/mysql/shop.sql', 'CREATE TABLE t (id INT);');

    $tar = $root.'/backup.tar';
    $archive = new PharData($tar);
    $archive->addFile($root.'/homedir/'.$this->domain.'/public_html/index.php', 'homedir/'.$this->domain.'/public_html/index.php');
    $archive->addFile($root.'/mysql/shop.sql', 'mysql/shop.sql');

    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();

    $this->actingAs($admin)
        ->post('/admin/import', [
            'archive' => new UploadedFile($tar, 'backup.tar', 'application/x-tar', null, true),
            'account_id' => $owner->id,
            'dry_run' => true,
        ])
        ->assertSessionHas('dryRun');

    expect(Website::query()->where('user_id', $owner->id)->count())->toBe(0);
});

it('writes the spam score into the sieve of one mailbox', function () {
    $owner = User::factory()->create(['username' => 'spamfold']);
    MailAccount::query()->create([
        'user_id' => $owner->id,
        'email' => 'one@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 500,
        'password' => 'Strong-pass1',
        'spam_filter' => true,
        'spam_score' => 3,
        'status' => 'active',
    ]);

    $lines = app(MailProvisioner::class)->lines($owner);

    expect($lines['sieve'])->toHaveKey('one@'.$this->domain)
        ->and($lines['sieve']['one@'.$this->domain])->toContain('X-Spam-Score')
        ->and($lines['sieve']['one@'.$this->domain])->toContain('"3"')
        ->and($lines['spam_score'])->toBe(3.0);
});

it('queues the resource limits of an account', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create([
        'username' => 'capme',
        'max_cpu_percent' => 50,
        'max_memory_mb' => 512,
        'max_processes' => 20,
    ]);
    $site = Website::factory()->create(['user_id' => $owner->id, 'domain' => $this->domain]);

    $this->actingAs($admin)
        ->post('/websites/'.$site->id.'/resource-limits')
        ->assertSessionHas('success');

    $task = HostTask::query()->latest('id')->first();

    expect($task)->not->toBeNull()
        ->and($task->command)->toContain('freenetly-capme.slice')
        ->and($task->command)->toContain('MemoryMax=512M')
        ->and($task->command)->toContain('CPUQuota=50');
});

it('writes an audit row for a parity action', function () {
    $owner = User::factory()->create();
    $site = Website::factory()->create(['user_id' => $owner->id, 'domain' => $this->domain]);

    $this->actingAs($owner)
        ->post('/websites/'.$site->id.'/redirects', [
            'from_path' => '/old',
            'to_url' => 'https://example.com/new',
            'status_code' => 301,
        ])
        ->assertSessionHasNoErrors();

    expect(AuditLog::query()->where('action', 'website.redirect_added')->exists())->toBeTrue();
});

it('tells an administrator about a failed scheduled step', function () {
    config(['panel.notifications.mail' => true]);

    $admin = User::factory()->admin()->create();

    HostTask::query()->create([
        'kind' => 'other',
        'label' => 'Scheduled step that broke',
        'command' => 'true',
        'status' => 'failed',
        'output' => 'It broke.',
        'attempts' => 1,
    ]);

    $this->artisan('panel:watch')->assertExitCode(0);

    expect(Alert::query()->where('user_id', $admin->id)->where('kind', 'scheduled-failure')->count())->toBe(1)
        ->and(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);

    $this->artisan('panel:watch')->assertExitCode(0);

    expect(Alert::query()->where('user_id', $admin->id)->count())->toBe(1)
        ->and(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
});
