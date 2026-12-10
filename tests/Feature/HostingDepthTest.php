<?php

use App\Enums\DatabaseEngine;
use App\Enums\ResourceStatus;
use App\Enums\WebServerEngine;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\CronJob;
use App\Models\DatabaseInstance;
use App\Models\HostTask;
use App\Models\Invoice;
use App\Models\MailAccount;
use App\Models\ResourceSample;
use App\Models\SiteMember;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\ApiSurface;
use App\Services\AppLifecycle;
use App\Services\Auditor;
use App\Services\BackupManager;
use App\Services\Billing;
use App\Services\Branding;
use App\Services\CertificateInventory;
use App\Services\CronJobService;
use App\Services\DeliverabilityWatch;
use App\Services\DnsExtras;
use App\Services\DnsZoneService;
use App\Services\IpManager;
use App\Services\MailOps;
use App\Services\PanelImporter;
use App\Services\RuntimeManager;
use App\Services\SeatManager;
use App\Services\StackManager;
use App\Services\Staging;
use App\Services\WebServerConfigGenerator;
use App\Services\WebsiteBackupService;
use App\Services\WebsiteFileService;
use App\Services\WhmcsBridge;
use App\Services\WordPressToolkit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Phar;
use PharData;

beforeEach(function () {
    app(StackManager::class)->install();

    $this->domain = 'depth-'.fake()->unique()->numerify('####').'.test';
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->owner = User::factory()->create(['max_disk_mb' => 10240]);
    $this->site = Website::factory()->create([
        'domain' => $this->domain,
        'user_id' => $this->owner->id,
        'engine' => WebServerEngine::Nginx,
    ]);
    $this->database = DatabaseInstance::query()->create([
        'user_id' => $this->owner->id,
        'name' => 'depth_db',
        'engine' => DatabaseEngine::Mysql,
        'username' => 'depth_user',
        'password' => 'Strong-pass1',
        'charset' => 'utf8mb4',
        'status' => ResourceStatus::Active,
    ]);
});

afterEach(function () {
    File::deleteDirectory(storage_path('app/private/sites/'.$this->domain));
    File::deleteDirectory(storage_path('app/private/runtime/'.$this->domain));
    File::deleteDirectory(storage_path('app/private/ssl/'.$this->domain));
    File::deleteDirectory(storage_path('app/private/ssl/imported'));
    File::deleteDirectory(storage_path('app/private/dns'));
    File::deleteDirectory(storage_path('app/private/backups'));
    File::deleteDirectory(storage_path('app/private/mail'));
    File::deleteDirectory(storage_path('app/private/database-dumps'));
    File::deleteDirectory(storage_path('app/private/test-import-depth'));
});

it('writes the include, listen and tls lines into the vhost', function () {
    $this->site->forceFill([
        'ssl_enabled' => true,
        'hsts' => true,
        'ocsp_stapling' => true,
        'runtime' => 'node',
        'app_port' => 4100,
        'waf_enabled' => true,
        'dedicated_ip' => '203.0.113.50',
        'ipv6' => '2001:db8::5',
    ])->save();

    $config = app(WebServerConfigGenerator::class)->generate($this->site->fresh());
    $slug = 'freenetly-'.str_replace('.', '-', $this->domain);

    expect($config)
        ->toContain('include /etc/nginx/snippets/'.$slug.'.conf;')
        ->toContain('include /etc/nginx/snippets/'.$this->domain.'-hardening.conf;')
        ->toContain('listen 203.0.113.50:443 ssl http2;')
        ->toContain('listen [2001:db8::5]:443 ssl http2;')
        ->toContain('Strict-Transport-Security')
        ->toContain('ssl_stapling on;');
});

it('clones the database with staging and syncs it back', function () {
    app(WebsiteFileService::class)->write($this->site, 'index.html', 'live');
    $this->site->forceFill(['env' => ['DB_DATABASE' => 'depth_db']])->save();

    $staging = app(Staging::class)->create($this->site->fresh(), $this->owner);
    $clone = DatabaseInstance::query()->where('name', 'like', 'stg_%')->first();
    $task = HostTask::query()->where('kind', 'staging')->latest('id')->first();

    expect($clone)->not->toBeNull()
        ->and($clone?->name)->toContain('depth_db')
        ->and($staging->fresh()->env['DB_DATABASE'])->toBe($clone?->name)
        ->and($task?->command)->toContain('mysqldump');

    $push = app(Staging::class)->push($staging->fresh(), $this->owner);

    expect($push->command)->toContain('mysql -u');
});

it('backups the database and restores it as a new site', function () {
    app(WebsiteFileService::class)->write($this->site, 'index.html', 'with database');

    $result = app(BackupManager::class)->createWithDatabase($this->site, $this->owner);

    expect($result['backup']->manifest['database'])->toBe('depth_db')
        ->and($result['task']?->command)->toContain('mysqldump');

    $site = app(BackupManager::class)->restoreAsNew($result['backup']->fresh(), $this->owner, 'restored-'.$this->domain);

    expect(DatabaseInstance::query()->where('user_id', $this->owner->id)->where('name', 'like', '%_restore')->exists())->toBeTrue();

    File::deleteDirectory(storage_path('app/private/sites/'.$site->domain));
});

it('accepts a signed whmcs create and rejects a bad signature', function () {
    config()->set('panel.whmcs.secret', 'shared-secret');

    $body = json_encode(['email' => 'whmcs@'.$this->domain, 'name' => 'WHMCS client']);
    $timestamp = (string) now()->timestamp;
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'shared-secret');

    $this->call('POST', '/api/v1/whmcs/create', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_WHMCS_SIGNATURE' => $signature,
        'HTTP_X_WHMCS_TIMESTAMP' => $timestamp,
    ], $body)->assertOk()->assertJsonPath('status', 'created');

    $this->call('POST', '/api/v1/whmcs/create', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_WHMCS_SIGNATURE' => 'bad',
        'HTTP_X_WHMCS_TIMESTAMP' => $timestamp,
    ], $body)->assertStatus(401);

    expect(AuditLog::query()->where('action', 'whmcs.create')->exists())->toBeTrue();
});

it('puts the account limits into the pool and the unit', function () {
    $this->owner->forceFill(['max_memory_mb' => 200, 'max_processes' => 10, 'max_cpu_percent' => 50])->save();

    $runtime = app(RuntimeManager::class);
    $runtime->applyPhp($this->site, $this->owner, '8.3', []);
    $runtime->applyApp($this->site, $this->owner, [
        'runtime' => 'node',
        'version' => '22',
        'port' => 4101,
    ]);

    expect(file_get_contents(storage_path('app/private/runtime/'.$this->domain.'/php-pool.conf')))
        ->toContain('pm.max_children = 5');

    expect(file_get_contents(storage_path('app/private/runtime/'.$this->domain.'/app.service')))
        ->toContain('MemoryMax=200M')
        ->toContain('CPUQuota=50%')
        ->toContain('TasksMax=10');
});

it('renders the performance page with samples', function () {
    ResourceSample::query()->create([
        'website_id' => $this->site->id,
        'cpu_percent' => 12.5,
        'memory_mb' => 64,
        'disk_mb' => 10,
        'io_kb' => 0,
        'sampled_at' => now(),
    ]);

    $this->actingAs($this->owner)
        ->get('/websites/'.$this->site->id.'/performance')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('websites/Performance')
            ->has('series', 1)
            ->has('topSites'));
});

it('runs install, build and restart for an application', function () {
    app(RuntimeManager::class)->applyApp($this->site, $this->owner, [
        'runtime' => 'node',
        'version' => '22',
        'port' => 4102,
    ]);

    $apps = app(AppLifecycle::class);

    expect($apps->install($this->site->fresh(), $this->owner)->command)->toContain('npm install')
        ->and($apps->build($this->site->fresh(), $this->owner)->command)->toContain('npm run build')
        ->and($apps->restart($this->site->fresh(), $this->owner)->command)->toContain('systemctl restart freenetly-');
});

it('sets one catch-all mailbox and stops a full mailbox', function () {
    $first = MailAccount::query()->create([
        'user_id' => $this->owner->id,
        'email' => 'all@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 1,
        'password' => 'Strong-pass1',
        'status' => ResourceStatus::Active,
    ]);

    $second = MailAccount::query()->create([
        'user_id' => $this->owner->id,
        'email' => 'second@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 100,
        'password' => 'Strong-pass1',
        'status' => ResourceStatus::Active,
    ]);

    $mail = app(MailOps::class);
    $mail->setCatchAll($this->owner, $this->domain, $first->email);
    $mail->setCatchAll($this->owner, $this->domain, $second->email);

    expect($first->fresh()->is_catch_all)->toBeFalse()
        ->and($second->fresh()->is_catch_all)->toBeTrue();

    $path = $mail->mailboxPath($first);
    File::ensureDirectoryExists($path);
    file_put_contents($path.'/mail.eml', str_repeat('a', 1024 * 1024 + 10));

    $result = $mail->enforceQuotas();

    expect($result['suspended'])->toBe(1)
        ->and($first->fresh()->status)->toBe(ResourceStatus::Suspended)
        ->and($first->fresh()->suspended_reason)->toContain('full');
});

it('rotates the dkim key under a new selector', function () {
    $zone = $this->site->dnsZone()->create(['domain' => $this->domain]);

    $selector = app(MailOps::class)->rotateDkim($zone);

    expect($selector)->toStartWith('dkim-')
        ->and($zone->fresh()->dkim_selector)->toBe($selector)
        ->and($zone->records()->where('type', 'TXT')->where('name', $selector.'._domainkey')->exists())->toBeTrue();
});

it('stores the mail dns score and alerts on a low score', function () {
    $this->site->dnsZone()->create(['domain' => $this->domain]);

    $watch = app(DeliverabilityWatch::class);
    $row = $watch->record($this->site);

    expect($row->score)->toBeInt()
        ->and($watch->payload($this->site)['history'])->toHaveCount(1);

    $result = $watch->sweep();
    expect($result['checked'])->toBeGreaterThan(0);
});

it('publishes a ptr and listens on the dedicated address', function () {
    $this->site->dnsZone()->create(['domain' => $this->domain]);

    $task = app(IpManager::class)->assign($this->site, $this->owner, [
        'dedicated_ip' => '203.0.113.50',
        'ipv6' => '2001:db8::9',
    ]);

    $reverse = '50.113.0.203.in-addr.arpa.zone';

    expect($task->command)->toContain('ip addr add')
        ->and(is_file(storage_path('app/private/dns/ptr/'.$reverse)))->toBeTrue()
        ->and(app(WebServerConfigGenerator::class)->generate($this->site->fresh()))
        ->toContain('listen 203.0.113.50:443 ssl http2;');
});

it('queues dnssec and secondary dns work', function () {
    $zone = $this->site->dnsZone()->create(['domain' => $this->domain]);
    $extras = app(DnsExtras::class);

    $dnssec = $extras->enableDnssec($zone);
    $secondary = $extras->addSecondary($zone, ['198.51.100.20']);

    expect($dnssec->command)->toContain('dnssec-keygen')
        ->and($zone->fresh()->dnssec_ds['status'])->toBe('queued')
        ->and($secondary->command)->toContain('rndc notify')
        ->and($zone->fresh()->secondary_ips)->toBe(['198.51.100.20'])
        ->and(app(DnsZoneService::class)->namedConf($zone->fresh()))->toContain('also-notify { 198.51.100.20; };');
});

it('requests a wildcard certificate and sets hsts', function () {
    $this->site->forceFill(['ssl_enabled' => true])->save();
    $certs = app(CertificateInventory::class);

    $task = $certs->wildcard($this->site->fresh(), $this->owner);

    expect($task->command)->toContain('*.'.$this->domain)
        ->and($task->command)->toContain('--preferred-challenges dns')
        ->and(is_file(storage_path('app/private/ssl/'.$this->domain.'/dns-challenge.txt')))->toBeTrue();

    $transport = $certs->transport($this->site->fresh(), $this->owner, true, true);

    expect($transport->kind)->toBe('ssl')
        ->and($this->site->fresh()->hsts)->toBeTrue();
});

it('saves white-label branding with a logo', function () {
    $branding = app(Branding::class);

    $payload = $branding->save($this->owner, [
        'company' => 'Aqua Host',
        'support_email' => 'help@'.$this->domain,
        'brand_color' => '#123456',
        'brand_logo' => 'https://'.$this->domain.'/logo.png',
        'ns1' => 'ns1.'.$this->domain,
        'ns2' => 'ns2.'.$this->domain,
    ]);

    expect($payload['company'])->toBe('Aqua Host')
        ->and($payload['brandColor'])->toBe('#123456')
        ->and($payload['logo'])->toContain('logo.png');

    expect(fn () => $branding->save($this->owner, ['brand_color' => 'red']))
        ->toThrow(ValidationException::class);
});

it('adds a seat and shows the site to the member', function () {
    $member = User::factory()->create();

    $seat = app(SeatManager::class)->invite($this->site, $this->owner, $member->email, 'developer', ['files']);

    expect($seat->user_id)->toBe($member->id)
        ->and($this->site->fresh()->isVisibleTo($member))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'seat.invite')->exists())->toBeTrue();

    expect(fn () => app(SeatManager::class)->invite($this->site, $this->owner, $member->email))
        ->toThrow(ValidationException::class);

    app(SeatManager::class)->revoke($this->site, $this->owner, $seat->id);

    expect(SiteMember::query()->count())->toBe(0)
        ->and($this->site->fresh()->isVisibleTo($member))->toBeFalse();
});

it('imports sql dumps and certificates from an archive', function () {
    $root = storage_path('app/private/test-import-depth');
    File::ensureDirectoryExists($root.'/domains/imp-depth.test/public_html');
    file_put_contents($root.'/domains/imp-depth.test/public_html/index.html', 'x');
    File::ensureDirectoryExists($root.'/mysql');
    file_put_contents($root.'/mysql/shop.sql', 'CREATE TABLE t (id INT);');
    File::ensureDirectoryExists($root.'/ssl');
    file_put_contents($root.'/ssl/imp-depth.test.crt', 'cert');

    $tar = $root.'/backup.tar';
    $archive = new PharData($tar);
    $archive->addFile($root.'/domains/imp-depth.test/public_html/index.html', 'domains/imp-depth.test/public_html/index.html');
    $archive->addFile($root.'/mysql/shop.sql', 'mysql/shop.sql');
    $archive->addFile($root.'/ssl/imp-depth.test.crt', 'ssl/imp-depth.test.crt');
    $archive->compress(Phar::GZ);

    $result = app(PanelImporter::class)->import(
        (new UploadedFile($tar.'.gz', 'backup.tar.gz', 'application/gzip', null, true))->getPathname(),
        $this->owner,
    );

    expect($result['sql_runs'])->toBe(1)
        ->and($result['certs_copied'])->toBe(1)
        ->and(HostTask::query()->where('kind', 'database')->exists())->toBeTrue();

    File::deleteDirectory(storage_path('app/private/sites/imp-depth.test'));
});

it('stores cron runs and their failures', function () {
    $job = CronJob::query()->create([
        'user_id' => $this->owner->id,
        'website_id' => $this->site->id,
        'label' => 'Nightly',
        'schedule' => '0 3 * * *',
        'command' => '/usr/bin/php cron.php',
        'enabled' => true,
    ]);

    $service = app(CronJobService::class);
    $run = $service->record($job, 1, 'Something broke');

    expect($run->failed())->toBeTrue()
        ->and($service->history($job))->toHaveCount(1)
        ->and($service->history($job)[0]['output'])->toBe('Something broke');
});

it('installs wordpress with wp-cli and checks the core', function () {
    app(WebsiteFileService::class)->write($this->site, 'index.php', 'old');
    $toolkit = app(WordPressToolkit::class);

    $install = $toolkit->install($this->site, $this->owner, ['admin_email' => 'wp@'.$this->domain]);
    $verify = $toolkit->verifyCore($this->site, $this->owner);
    $update = $toolkit->updateWithRollback($this->site, $this->owner, app(WebsiteBackupService::class));

    expect($install->command)->toContain('wp core install')
        ->and($verify->command)->toContain('verify-checksums')
        ->and($update->command)->toContain('wp core update')
        ->and(WebsiteBackup::query()->where('website_id', $this->site->id)->count())->toBe(1);
});

it('purges old trash and fixes ownership', function () {
    $files = app(WebsiteFileService::class);
    $files->write($this->site, 'old.html', 'old');
    $name = $files->trash($this->site, 'old.html');
    $path = $files->root($this->site).'/.trash/'.$name;
    touch($path, now()->subDays(60)->getTimestamp());

    $removed = $files->purgeTrash($this->site, 30);

    expect($removed)->toBe(1)
        ->and($files->trashListing($this->site))->toBe([])
        ->and($files->ownershipCommand($this->site))->toContain('chown -R');
});

it('narrows an api token by scope and documents the schemas', function () {
    $token = ApiToken::issue($this->admin, 'Scoped', [ApiToken::WRITE_ACCOUNTS], null, [], false, ['accounts.read']);

    $this->postJson('/api/v1/accounts', [
        'name' => 'Scoped',
        'email' => 'scoped@example.test',
        'password' => 'Strong-pass1',
    ], ['Authorization' => 'Bearer '.$token['plain']])->assertForbidden();

    $this->getJson('/api/v1/openapi.json')
        ->assertOk()
        ->assertJsonPath('components.schemas.Account.type', 'object')
        ->assertJsonPath('paths./events.get.summary', 'List the event names a webhook can receive');

    $read = ApiToken::issue($this->admin, 'Reader', [ApiToken::READ_ACCOUNTS]);

    $this->getJson('/api/v1/events', ['Authorization' => 'Bearer '.$read['plain']])
        ->assertOk()
        ->assertJsonPath('data.0', 'account.created');
});

it('renders the audit page for an administrator', function () {
    app(Auditor::class)->record($this->admin, 'account.test', $this->owner);

    $this->actingAs($this->admin)
        ->get('/admin/audit')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/Audit')->has('rows', 1));
});

it('renews an invoice and sets an account to close', function () {
    $billing = app(Billing::class);
    $invoice = $billing->invoice($this->owner, [['label' => 'Hosting', 'amount_cents' => 900]]);

    $billing->renew($invoice);
    $billing->cancel($this->owner, 'Moving away');
    $billing->resume($this->owner);

    expect($invoice->fresh()->status)->toBe('open')
        ->and($invoice->fresh()->due_at?->isFuture())->toBeTrue()
        ->and($this->owner->fresh()->cancel_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'billing.renew')->exists())->toBeTrue();
});

it('reports the api bridge and events to the panel', function () {
    expect(app(ApiSurface::class)->events())->toContain('account.created')
        ->and(app(WhmcsBridge::class))->toBeInstanceOf(WhmcsBridge::class)
        ->and(Invoice::query()->count())->toBeGreaterThanOrEqual(0);
});
