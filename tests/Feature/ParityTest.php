<?php

use App\Models\ApiRequestLog;
use App\Models\ApiToken;
use App\Models\BlockedIp;
use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\Plan;
use App\Models\SslCertificate;
use App\Models\User;
use App\Models\Webhook;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\AccountService;
use App\Services\BackupScheduler;
use App\Services\MailProvisioner;
use App\Services\SecurityGuard;
use App\Services\StackManager;
use App\Services\WebsiteBackupService;
use App\Services\WebsiteFileService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Phar;
use PharData;

beforeEach(function () {
    app(StackManager::class)->install();

    $this->domain = 'parity-'.fake()->unique()->numerify('####').'.test';
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->owner = User::factory()->create();
    $this->site = Website::factory()->create([
        'domain' => $this->domain,
        'user_id' => $this->owner->id,
        'ssl_enabled' => true,
        'autossl' => true,
    ]);
});

afterEach(function () {
    File::deleteDirectory(storage_path('app/private/sites/'.$this->domain));
    File::deleteDirectory(storage_path('app/private/mail/'.$this->owner->username));
    File::deleteDirectory(storage_path('app/private/backups/'.$this->site->id));
    File::deleteDirectory(storage_path('app/private/imports'));
    File::deleteDirectory(storage_path('app/private/test-import'));
    File::delete(storage_path('app/private/dns/'.$this->domain.'.zone'));
});

it('adds a subdomain with its own zone', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/domains', [
            'domain' => 'shop.'.$this->domain,
            'kind' => 'subdomain',
        ])
        ->assertRedirect();

    $child = Website::query()->where('domain', 'shop.'.$this->domain)->sole();

    expect($child->parent_id)->toBe($this->site->id)
        ->and($child->dnsZone()->where('domain', $child->domain)->exists())->toBeTrue();
});

it('saves a catch-all and writes it into the mail maps', function () {
    $this->actingAs($this->owner)
        ->post('/mail/domains', ['domain' => $this->domain, 'catch_all' => 'inbox@'.$this->domain])
        ->assertRedirect();

    $lines = app(MailProvisioner::class)->lines($this->owner);

    expect($lines['virtual'])->toContain('@'.$this->domain.' inbox@'.$this->domain);
});

it('writes an autoresponder script and a spam filter file', function () {
    $mailbox = MailAccount::query()->create([
        'user_id' => $this->owner->id,
        'email' => 'away@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 512,
        'password' => 'mail-pass-1',
        'autoresponder' => 'I am away until Monday.',
        'autoresponder_subject' => 'Away',
        'spam_filter' => true,
        'status' => 'active',
    ]);

    $lines = app(MailProvisioner::class)->lines($this->owner);
    $task = app(MailProvisioner::class)->apply($this->owner);

    expect($lines['sieve'][$mailbox->email])->toContain('vacation')
        ->and($lines['spam'])->toContain($mailbox->email)
        ->and($task->command)->toContain('sievec')
        ->and($task->command)->toContain('user_prefs');
});

it('makes a scheduled backup and prunes old archives', function () {
    app(WebsiteFileService::class)->write($this->site, 'index.html', '<h1>Hi</h1>');
    $this->site->update(['backup_frequency' => 'daily', 'backup_keep' => 2]);

    $this->artisan('panel:backups')->assertSuccessful();

    expect(WebsiteBackup::query()->where('website_id', $this->site->id)->count())->toBe(1);

    app(WebsiteBackupService::class)->create($this->site);
    app(WebsiteBackupService::class)->create($this->site);
    app(WebsiteBackupService::class)->create($this->site);

    expect(app(BackupScheduler::class)->prune($this->site))->toBeGreaterThan(0)
        ->and(WebsiteBackup::query()->where('website_id', $this->site->id)->count())->toBe(2);
});

it('queues one certificate for a site without one', function () {
    $this->artisan('panel:autossl')->assertSuccessful();
    $this->artisan('panel:autossl')->assertSuccessful();

    expect(SslCertificate::query()->where('website_id', $this->site->id)->value('status'))->toBe('queued')
        ->and(HostTask::query()->where('website_id', $this->site->id)->where('kind', 'ssl')->count())->toBe(1);
});

it('blocks an address after repeated failed sign-ins', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', ['email' => 'wrong@example.com', 'password' => 'bad-pass']);
    }

    expect(app(SecurityGuard::class)->isBlocked('127.0.0.1'))->toBeTrue();

    $this->get('/login')->assertStatus(429);
});

it('signs an account out from an address that is not allowed', function () {
    $this->owner->forceFill(['login_ips' => '203.0.113.9'])->save();

    $this->actingAs($this->owner)->get('/')->assertRedirect('/login');
});

it('refuses a weak password', function () {
    expect(app(SecurityGuard::class)->passwordError('weakpass'))->not->toBeNull()
        ->and(app(SecurityGuard::class)->passwordError('Strong-pass1'))->toBeNull();

    $this->expectException(ValidationException::class);

    app(AccountService::class)->changePassword($this->admin, $this->owner, 'weakpass');
});

it('writes the php settings of a site', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/php-settings', [
            'php_settings' => ['memory_limit' => '256M', 'max_execution_time' => '300'],
        ])
        ->assertRedirect();

    $path = app(WebsiteFileService::class)->root($this->site).'/.user.ini';

    expect(file_get_contents($path))->toContain('memory_limit = 256M')
        ->and($this->site->fresh()->php_settings['memory_limit'])->toBe('256M');
});

it('imports records from a zone file', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/dns/import', [
            'zone' => "shop 3600 IN A 203.0.113.10\n@ 3600 IN MX 10 mail.".$this->domain."\n",
        ])
        ->assertRedirect();

    $zone = $this->site->dnsZone()->sole();

    expect($zone->records()->where('name', 'shop')->where('type', 'A')->exists())->toBeTrue()
        ->and($zone->records()->where('type', 'MX')->where('priority', 10)->exists())->toBeTrue();
});

it('lets a reseller make a plan inside its own limits', function () {
    $reseller = User::factory()->create(['role' => 'reseller', 'max_websites' => 5]);

    $this->actingAs($reseller)
        ->post('/reseller/plans', [
            'name' => 'Starter',
            'limits' => ['websites' => '10', 'databases' => '1', 'mailboxes' => '1', 'ftp_accounts' => '1', 'disk_mb' => '100'],
        ])
        ->assertSessionHasErrors('limits.websites');

    $this->actingAs($reseller)
        ->post('/reseller/plans', [
            'name' => 'Starter',
            'limits' => ['websites' => '3', 'databases' => '1', 'mailboxes' => '1', 'ftp_accounts' => '1', 'disk_mb' => '100'],
        ])
        ->assertRedirect();

    expect(Plan::query()->where('name', 'Starter')->value('owner_id'))->toBe($reseller->id);
});

it('serves the new hosting calls over the api', function () {
    $token = ApiToken::issue($this->admin, 'Hosting', [ApiToken::READ_ACCOUNTS, ApiToken::WRITE_ACCOUNTS]);

    $this->getJson('/api/v1/websites', ['Authorization' => 'Bearer '.$token['plain']])
        ->assertOk()
        ->assertJsonPath('data.0.domain', $this->domain);

    $this->postJson('/api/v1/websites/'.$this->site->id.'/dns', [
        'name' => 'api',
        'type' => 'A',
        'content' => '203.0.113.55',
    ], ['Authorization' => 'Bearer '.$token['plain']])->assertCreated();

    $this->postJson('/api/v1/mail', [
        'email' => 'api@'.$this->domain,
        'quota_mb' => 100,
    ], ['Authorization' => 'Bearer '.$token['plain']])->assertCreated();

    $this->postJson('/api/v1/webhooks', [
        'url' => 'https://hooks.example.test/panel',
        'events' => ['account.created'],
    ], ['Authorization' => 'Bearer '.$token['plain']])->assertCreated();
});

it('sends a signed webhook when an account is made', function () {
    Http::fake();
    Webhook::query()->create([
        'user_id' => $this->admin->id,
        'url' => 'https://hooks.example.test/panel',
        'secret' => 'top-secret',
        'events' => ['*'],
        'active' => true,
    ]);

    app(AccountService::class)->create($this->admin, [
        'email' => 'hooked@example.com',
        'password' => 'Strong-pass1',
    ]);

    Http::assertSent(fn ($request): bool => $request->url() === 'https://hooks.example.test/panel'
        && $request['event'] === 'account.created');
});

it('answers the extra whm calls', function () {
    $token = ApiToken::issue($this->admin, 'WHM', [ApiToken::WHM]);

    $this->postJson('/json-api/modifyacct', ['user' => $this->owner->username, 'maxftp' => 3], ['Authorization' => 'WHM root:'.$token['plain']])
        ->assertOk()
        ->assertJsonPath('metadata.result', 1);

    expect($this->owner->fresh()->max_ftp_accounts)->toBe(3);

    $this->getJson('/json-api/listzones', ['Authorization' => 'WHM root:'.$token['plain']])
        ->assertOk()
        ->assertJsonPath('metadata.command', 'listzones');

    $this->getJson('/json-api/myprivs', ['Authorization' => 'WHM root:'.$token['plain']])
        ->assertOk()
        ->assertJsonPath('metadata.result', 1);
});

it('imports a directadmin archive', function () {
    $root = storage_path('app/private/test-import');
    File::ensureDirectoryExists($root.'/domains/imp.test/public_html');
    file_put_contents($root.'/domains/imp.test/public_html/index.html', '<h1>moved</h1>');
    File::ensureDirectoryExists($root.'/domains/imp.test/imap/info');
    file_put_contents($root.'/domains/imp.test/imap/info/mailbox', 'x');

    $tar = $root.'/backup.tar';
    $archive = new PharData($tar);
    $archive->addFile($root.'/domains/imp.test/public_html/index.html', 'domains/imp.test/public_html/index.html');
    $archive->addFile($root.'/domains/imp.test/imap/info/mailbox', 'domains/imp.test/imap/info/mailbox');
    $archive->compress(Phar::GZ);

    $file = new UploadedFile($tar.'.gz', 'backup.tar.gz', 'application/gzip', null, true);

    $this->actingAs($this->admin)
        ->post('/admin/import', ['archive' => $file, 'account_id' => $this->owner->id])
        ->assertRedirect();

    expect(Website::query()->where('domain', 'imp.test')->exists())->toBeTrue()
        ->and(MailAccount::query()->where('email', 'info@imp.test')->exists())->toBeTrue();
});

it('ends an expired trial and prunes old logs', function () {
    $trial = User::factory()->create(['trial_ends_at' => now()->subDay()]);
    ApiRequestLog::query()->create([
        'user_id' => $trial->id,
        'method' => 'GET',
        'path' => '/api/v1/ping',
        'status' => 200,
        'created_at' => now()->subDays(45),
    ]);

    $this->artisan('panel:lifecycle')->assertSuccessful();
    $this->artisan('panel:prune')->assertSuccessful();

    expect($trial->fresh()->isSuspended())->toBeTrue()
        ->and(ApiRequestLog::query()->count())->toBe(0);
});

it('shows server health and queues a restart', function () {
    $this->actingAs($this->admin)
        ->get('/admin/health')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/Health')->has('server'));

    $this->actingAs($this->admin)
        ->post('/admin/health/restart', ['service' => 'apache2'])
        ->assertRedirect();

    expect(HostTask::query()->where('kind', 'other')->where('command', 'like', '%systemctl restart%apache2%')->exists())->toBeTrue();
});

it('shows blocked addresses and removes one', function () {
    $block = BlockedIp::query()->create([
        'ip' => '198.51.100.7',
        'attempts' => 5,
        'blocked_until' => now()->addMinutes(10),
        'reason' => 'Test',
    ]);

    $this->actingAs($this->admin)
        ->get('/admin/security')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/Security')->has('blocked'));

    $this->actingAs($this->admin)->delete('/admin/security/'.$block->id)->assertRedirect();

    expect(BlockedIp::query()->count())->toBe(0);
});
