<?php

use App\Models\ActivityLog;
use App\Models\DatabaseInstance;
use App\Models\LoginEvent;
use App\Models\Plan;
use App\Models\StackInstall;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\AccountLimits;
use App\Services\DiskUsage;
use App\Services\StackManager;
use App\Services\WebsiteBackupService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(StackManager::class)->install();
});

it('searches and filters the account list', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['name' => 'Maya Chen', 'email' => 'maya@example.com']);
    User::factory()->create(['name' => 'Owen Feld', 'email' => 'owen@example.com', 'suspended_at' => now()]);

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['q' => 'maya']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('users', 1)
            ->where('users.0.email', 'maya@example.com')
            ->where('pagination.total', 1));

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['status' => 'suspended']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('users', 1)
            ->where('users.0.email', 'owen@example.com'));
});

it('shows one account with its resources and usage', function () {
    $admin = User::factory()->admin()->create();
    $client = User::factory()->create();
    Website::factory()->create(['user_id' => $client->id]);

    $this->actingAs($admin)
        ->get(route('admin.users.show', $client))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/UserDetail')
            ->where('account.email', $client->email)
            ->has('resources.websites', 1)
            ->where('limits.websites.used', 1)
            ->has('logins'));
});

it('uses the plan limits and lets one account override them', function () {
    $plan = Plan::factory()->create(['max_websites' => 2, 'max_mailboxes' => 4]);
    $user = User::factory()->create(['plan_id' => $plan->id]);
    $limits = app(AccountLimits::class);

    expect($limits->limit($user, 'websites'))->toBe(2)
        ->and($limits->limit($user, 'mailboxes'))->toBe(4);

    $user->update(['max_websites' => 7]);

    expect($limits->limit($user->fresh(), 'websites'))->toBe(7)
        ->and($limits->limit($user->fresh(), 'mailboxes'))->toBe(4);
});

it('creates a plan from the admin page', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.plans.store'), [
            'name' => 'Gold',
            'notes' => 'Big sites',
            'limits' => ['websites' => 30, 'databases' => 40],
        ])
        ->assertRedirect(route('admin.plans.index'));

    $plan = Plan::query()->where('name', 'Gold')->sole();

    expect($plan->max_websites)->toBe(30)
        ->and($plan->max_databases)->toBe(40);
});

it('sets a password from a signed invite link', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create(['password' => 'old-password-1']);

    $this->actingAs($admin)
        ->get(route('admin.users.invite', $user))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Invite')
            ->where('account.email', $user->email));

    $this->get(route('password.setup', $user))
        ->assertForbidden();

    $url = URL::temporarySignedRoute('password.setup', now()->addHour(), ['user' => $user->id]);

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/SetPassword'));

    $this->post($url, [
        'password' => 'New-password-1',
        'password_confirmation' => 'New-password-1',
    ])->assertRedirect(route('login'));

    expect(Hash::check('New-password-1', $user->fresh()->password))->toBeTrue();
});

it('lets an administrator work as an account and return', function () {
    $admin = User::factory()->admin()->create();
    $client = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.users.impersonate', $client))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('impersonator_id', $admin->id);

    expect(ActivityLog::query()->where('action', 'auth.impersonated')->count())->toBe(1);

    $this->actingAs($client)
        ->withSession(['impersonator_id' => $admin->id])
        ->post(route('impersonate.stop'))
        ->assertRedirect(route('admin.users.index'));

    expect(auth()->id())->toBe($admin->id);
});

it('suspends many accounts but keeps the administrator in place', function () {
    $admin = User::factory()->admin()->create();
    $client = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.users.bulk'), [
            'action' => 'suspend',
            'ids' => [$admin->id, $client->id],
        ])
        ->assertSessionHas('success');

    expect($client->fresh()->isSuspended())->toBeTrue()
        ->and($admin->fresh()->isSuspended())->toBeFalse();
});

it('exports the audit trail as a file', function () {
    ActivityLog::record('user.created', 'A test entry.', null, [], 'admin@example.com');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.activity.export'))
        ->assertOk()
        ->assertDownload();
});

it('removes audit entries older than the retention window', function () {
    $old = ActivityLog::record('user.created', 'Old entry.', null, [], 'someone@example.com');
    $old->forceFill(['created_at' => now()->subDays(400)])->save();

    ActivityLog::record('user.created', 'A fresh entry.');

    $this->artisan('activity:prune')->assertSuccessful();

    expect(ActivityLog::query()->find($old->id))->toBeNull()
        ->and(ActivityLog::query()->where('description', 'A fresh entry.')->exists())->toBeTrue();
});

it('records sign-in history', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));

    $this->post(route('logout'));

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');

    expect(LoginEvent::query()->where('user_id', $user->id)->where('successful', true)->count())->toBe(1)
        ->and(LoginEvent::query()->where('successful', false)->count())->toBe(1);
});

it('writes, restores and downloads a site backup', function () {
    $user = User::factory()->create();
    $root = storage_path('framework/testing/site-'.$user->id);
    File::ensureDirectoryExists($root);
    File::put($root.'/index.php', 'hello');

    $website = Website::factory()->create(['user_id' => $user->id, 'document_root' => $root]);
    $service = app(WebsiteBackupService::class);

    try {
        $this->actingAs($user)
            ->post(route('websites.backups.store', $website))
            ->assertRedirect();

        $backup = WebsiteBackup::query()->sole();
        expect(is_file($service->path($backup)))->toBeTrue();

        File::put($root.'/index.php', 'changed');

        $this->actingAs($user)
            ->post(route('websites.backups.restore', [$website, $backup]))
            ->assertRedirect();

        expect(File::get($root.'/index.php'))->toBe('hello');

        $this->actingAs($user)
            ->get(route('websites.backups.download', [$website, $backup]))
            ->assertOk()
            ->assertDownload($backup->filename);
    } finally {
        File::deleteDirectory($root);
        File::deleteDirectory($service->directory($website));
    }
});

it('changes the PHP version of one site', function () {
    $user = User::factory()->create();
    $website = Website::factory()->create(['user_id' => $user->id, 'php_version' => '8.1']);
    $target = app(StackManager::class)->phpVersions()[0];

    $this->actingAs($user)
        ->post(route('websites.php', $website), ['php_version' => $target])
        ->assertRedirect();

    expect($website->fresh()->php_version)->toBe($target)
        ->and(ActivityLog::query()->where('action', 'website.php')->count())->toBe(1);
});

it('counts real disk use of a website folder', function () {
    $user = User::factory()->create();
    DatabaseInstance::query()->create([
        'user_id' => $user->id,
        'name' => 'app_db',
        'engine' => 'mysql',
        'username' => 'app_user',
        'password' => 'secret-password',
        'charset' => 'utf8mb4',
        'size_mb' => 100,
        'status' => 'active',
    ]);

    $root = storage_path('framework/testing/disk-'.$user->id);
    File::ensureDirectoryExists($root);
    File::put($root.'/big.bin', str_repeat('x', 2048));

    Website::factory()->create(['user_id' => $user->id, 'document_root' => $root]);

    try {
        expect(app(DiskUsage::class)->forUser($user))->toBeGreaterThan(100);
    } finally {
        File::deleteDirectory($root);
    }
});

it('lists host steps the installer could not run', function () {
    StackInstall::query()->create([
        'stack' => 'hybrid',
        'method' => 'fast',
        'mode' => 'install',
        'status' => 'succeeded',
        'progress' => 100,
        'host_applied' => false,
        'components' => [],
        'php_versions' => ['8.4'],
        'steps' => [
            ['key' => 'packages', 'label' => 'Packages', 'status' => 'pending', 'detail' => 'Queued', 'command' => 'apt install nginx'],
            ['key' => 'test', 'label' => 'Configuration test', 'status' => 'ok', 'detail' => 'Fine'],
        ],
        'converted' => 0,
        'realigned' => 0,
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.commands'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Commands')
            ->has('commands', 1)
            ->where('commands.0.command', 'apt install nginx'));
});
