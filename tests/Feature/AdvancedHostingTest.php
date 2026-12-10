<?php

use App\Enums\DatabaseEngine;
use App\Enums\ResourceStatus;
use App\Models\ApiToken;
use App\Models\CronJob;
use App\Models\DatabaseInstance;
use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\Server;
use App\Models\SshKey;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\BackupManager;
use App\Services\Billing;
use App\Services\DatabaseToolkit;
use App\Services\Deliverability;
use App\Services\DnsExtras;
use App\Services\GitDeploy;
use App\Services\Hardening;
use App\Services\IpManager;
use App\Services\MailOps;
use App\Services\Monitor;
use App\Services\Provisioner;
use App\Services\RuntimeManager;
use App\Services\SshAccess;
use App\Services\StackManager;
use App\Services\Staging;
use App\Services\Webmail;
use App\Services\WebsiteBackupService;
use App\Services\WebsiteFileService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Phar;
use PharData;

beforeEach(function () {
    app(StackManager::class)->install();

    $this->domain = 'adv-'.fake()->unique()->numerify('####').'.test';
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->owner = User::factory()->create(['max_disk_mb' => 10240]);
    $this->site = Website::factory()->create([
        'domain' => $this->domain,
        'user_id' => $this->owner->id,
    ]);
    $this->database = DatabaseInstance::query()->create([
        'user_id' => $this->owner->id,
        'name' => 'adv_db',
        'engine' => DatabaseEngine::Mysql,
        'username' => 'adv_user',
        'password' => 'Strong-pass1',
        'charset' => 'utf8mb4',
        'status' => ResourceStatus::Active,
    ]);
});

afterEach(function () {
    File::deleteDirectory(storage_path('app/private/sites/'.$this->domain));
    File::deleteDirectory(storage_path('app/private/runtime/'.$this->domain));
    File::deleteDirectory(storage_path('app/private/hardening/'.$this->domain));
    File::deleteDirectory(storage_path('app/private/database-dumps'));
    File::deleteDirectory(storage_path('app/private/dns'));
    File::deleteDirectory(storage_path('app/private/mail'));
    File::deleteDirectory(storage_path('app/private/backups'));
});

it('writes a php pool and an app unit', function () {
    $runtime = app(RuntimeManager::class);

    $task = $runtime->applyPhp($this->site, $this->owner, '8.3', ['opcache', 'redis', 'bad-extension']);
    $path = storage_path('app/private/runtime/'.$this->domain.'/php-pool.conf');

    expect($this->site->fresh()->php_version)->toBe('8.3')
        ->and($this->site->fresh()->php_extensions)->toBe(['opcache', 'redis'])
        ->and(file_get_contents($path))->toContain('[freenetly-'.$this->domain.']')
        ->and($task->command)->toContain('systemctl reload php8.3-fpm');

    $app = $runtime->applyApp($this->site, $this->owner, [
        'runtime' => 'node',
        'version' => '22',
        'port' => 3100,
        'root' => '',
        'command' => 'npm start',
        'env' => ['app_env' => 'production'],
    ]);

    expect($this->site->fresh()->runtime)->toBe('node')
        ->and(file_get_contents(storage_path('app/private/runtime/'.$this->domain.'/app.service')))->toContain('Environment=APP_ENV=production')
        ->and($app->command)->toContain('systemctl enable --now freenetly-'.str_replace('.', '-', $this->domain));
});

it('refuses a port that another site uses', function () {
    Website::factory()->create(['app_port' => 3000, 'user_id' => $this->owner->id]);

    expect(fn () => app(RuntimeManager::class)->applyApp($this->site, $this->owner, [
        'runtime' => 'node',
        'version' => '22',
        'port' => 3000,
    ]))->toThrow(ValidationException::class);
});

it('measures a mailbox and reads a mail queue', function () {
    $account = MailAccount::query()->create([
        'user_id' => $this->owner->id,
        'email' => 'size@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 2,
        'password' => 'Strong-pass1',
        'status' => ResourceStatus::Active,
    ]);

    $ops = app(MailOps::class);
    $path = $ops->mailboxPath($account);
    File::ensureDirectoryExists($path);
    file_put_contents($path.'/mail.eml', str_repeat('a', 1024 * 1024));

    expect($ops->usedMb($account))->toBe(1);

    $queue = $ops->parseQueue("-Queue ID-  --Size-- ----Arrival Time---- -Sender/Recipient-------\nABC123* 1234 Tue Dec  9 10:00:00 sender@example.test\n                                         rcpt@example.test (mailbox full)\n");
    expect($queue['count'])->toBe(1)
        ->and($queue['items'][0]['recipient'])->toBe('rcpt@example.test');
});

it('adds a database user and a dump', function () {
    $toolkit = app(DatabaseToolkit::class);
    $user = $toolkit->addUser($this->database, $this->owner, ['username' => 'read_only', 'privileges' => ['SELECT']]);
    $task = $toolkit->dump($this->database, $this->owner);

    expect($user->username)->toBe('read_only')
        ->and($user->privileges)->toBe(['SELECT'])
        ->and($task->command)->toContain('mysqldump')
        ->and($this->database->fresh()->dump_path)->toContain('database-dumps');
});

it('zips, searches, trashes and restores site files', function () {
    $files = app(WebsiteFileService::class);
    $files->write($this->site, 'index.php', 'hello world');
    $files->write($this->site, 'css/app.css', 'body { color: red; }');

    $archive = $files->compress($this->site, ['css'], 'assets.zip');
    expect($archive)->toBe('assets.zip')
        ->and(is_file($files->root($this->site).'/assets.zip'))->toBeTrue();

    expect($files->search($this->site, 'hello'))->not->toBeEmpty()
        ->and($files->chmod($this->site, 'index.php', 0644))->toBe('644');

    $name = $files->trash($this->site, 'index.php');
    expect(file_exists($files->root($this->site).'/index.php'))->toBeFalse()
        ->and($files->restoreTrash($this->site, $name))->toBe('index.php');
});

it('samples a site and raises a disk alert', function () {
    $this->owner->forceFill(['max_disk_mb' => 1])->save();
    app(WebsiteFileService::class)->write($this->site, 'big.bin', str_repeat('x', 1024 * 1024 + 100));

    $sample = app(Monitor::class)->sample($this->site);

    expect($sample->disk_mb)->toBeGreaterThan(0)
        ->and(app(Monitor::class)->unreadCount($this->owner))->toBe(1);
});

it('finds obfuscated php and writes a waf rule', function () {
    app(WebsiteFileService::class)->write($this->site, 'evil.php', '<?php eval(base64_decode("bad"));');

    $scan = app(Hardening::class)->scan($this->site);

    expect(collect($scan->findings)->where('level', 'high'))->not->toBeEmpty();

    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/security', ['waf' => true, 'hotlink' => true])
        ->assertRedirect();

    expect($this->site->fresh()->waf_enabled)->toBeTrue()
        ->and(file_get_contents(storage_path('app/private/hardening/'.$this->domain.'/site.conf')))->toContain('modsecurity on');
});

it('connects a repository and verifies a webhook signature', function () {
    $git = app(GitDeploy::class);

    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/git', ['repo' => 'https://github.com/example/site.git', 'branch' => 'main'])
        ->assertRedirect();

    $this->site->refresh();
    expect($this->site->git_repo)->toBe('https://github.com/example/site.git')
        ->and($this->site->git_webhook_secret)->not->toBeEmpty();

    $body = '{"ref":"refs/heads/main"}';
    $signature = 'sha256='.hash_hmac('sha256', $body, $this->site->git_webhook_secret);

    $deployment = $git->webhook($this->site, $signature, $body);
    expect($deployment->status)->toBe('queued');

    expect(fn () => $git->webhook($this->site, 'sha256=bad', $body))
        ->toThrow(ValidationException::class);
});

it('copies a site to staging and pushes it back', function () {
    app(WebsiteFileService::class)->write($this->site, 'index.html', 'live');

    $staging = app(Staging::class)->create($this->site, $this->owner);

    expect($staging->domain)->toBe('staging.'.$this->domain)
        ->and(file_get_contents(app(WebsiteFileService::class)->root($staging).'/index.html'))->toBe('live');

    $task = app(Staging::class)->push($staging, $this->owner);

    expect($task->kind)->toBe('staging')
        ->and(WebsiteBackup::query()->where('website_id', $this->site->id)->count())->toBe(1);
});

it('makes a webmail link and discovery files', function () {
    $account = MailAccount::query()->create([
        'user_id' => $this->owner->id,
        'email' => 'sso@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 100,
        'password' => 'Strong-pass1',
        'status' => ResourceStatus::Active,
    ]);

    config()->set('panel.mail.webmail_url', 'https://webmail.example.test');

    $url = app(Webmail::class)->ssoUrl($account, $this->owner);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect(app(Webmail::class)->target($account, (string) $query['token']))->toContain('webmail.example.test')
        ->and(app(Webmail::class)->autodiscover($this->domain))->toContain('<Autodiscover');

    $fresh = app(Webmail::class)->ssoUrl($account, $this->owner);
    $this->get($fresh)->assertRedirect();
});

it('scores mail dns and adds a missing spf record', function () {
    $zone = $this->site->dnsZone()->create(['domain' => $this->domain]);
    $report = app(Deliverability::class)->report($this->site);

    expect($report['score'])->toBeLessThan(100)
        ->and(collect($report['checks'])->firstWhere('name', 'SPF')['pass'])->toBeFalse();

    app(Deliverability::class)->fix($this->site, 'spf');

    expect($zone->records()->where('type', 'TXT')->where('content', 'like', 'v=spf1%')->exists())->toBeTrue();
});

it('checks a backup and restores it into a new site', function () {
    app(WebsiteFileService::class)->write($this->site, 'index.html', 'backup me');
    $backup = app(WebsiteBackupService::class)->create($this->site, $this->owner);

    $result = app(BackupManager::class)->verify($backup);

    expect($result['ok'])->toBeTrue()
        ->and($result['files'])->toBeGreaterThan(0);

    $new = app(BackupManager::class)->restoreAsNew($backup, $this->owner, 'restored-'.$this->domain);

    expect($new->domain)->toBe('restored-'.$this->domain)
        ->and(file_get_contents(app(WebsiteFileService::class)->root($new).'/index.html'))->toBe('backup me');

    File::deleteDirectory(storage_path('app/private/sites/'.$new->domain));
});

it('makes an invoice and marks it overdue', function () {
    $billing = app(Billing::class);
    $invoice = $billing->invoice($this->owner, [['label' => 'Hosting', 'amount_cents' => 999]], now()->subDays(5));

    expect($invoice->amount())->toBe('USD 9.99')
        ->and($invoice->status)->toBe('open');

    $billing->overdue();

    expect($invoice->fresh()->status)->toBe('overdue');

    $paid = $billing->markPaid($invoice->fresh());
    expect($paid->status)->toBe('paid');
});

it('provisions a server with roles and a worker task', function () {
    $server = Server::query()->create(['name' => 'Node B', 'hostname' => 'b.example.test', 'ip' => '203.0.113.20']);

    $provisioner = app(Provisioner::class);
    $task = $provisioner->installWorker($server, $this->admin);
    $provisioner->setRoles($server, ['web', 'mail', 'bad-role']);
    $provisioner->ping($server);

    expect($task->server_id)->toBe($server->id)
        ->and($server->fresh()->roles)->toBe(['web', 'mail'])
        ->and($server->fresh()->last_seen_at)->not->toBeNull();
});

it('applies dns extras', function () {
    $zone = $this->site->dnsZone()->create(['domain' => $this->domain]);
    $extras = app(DnsExtras::class);

    $count = $extras->applyTemplate($zone, 'mail');
    expect($count)->toBeGreaterThan(0)
        ->and($zone->records()->where('type', 'MX')->exists())->toBeTrue();

    $extras->allowAxfr($zone, ['198.51.100.10']);
    expect($zone->fresh()->axfr_allow)->toBe(['198.51.100.10']);

    $extras->setPtr($zone, '203.0.113.10', 'mail.'.$this->domain);
    expect(is_file(storage_path('app/private/dns/ptr/10.113.0.203.in-addr.arpa.zone')))->toBeTrue();
});

it('adds and removes an ssh key', function () {
    $key = 'ssh-ed25519 '.base64_encode(random_bytes(48)).' user@test';

    $record = app(SshAccess::class)->add($this->owner, 'Laptop', $key);

    expect($record)->toBeInstanceOf(SshKey::class)
        ->and($record->fingerprint)->toContain('SHA256:')
        ->and(HostTask::query()->where('kind', 'ssh')->exists())->toBeTrue();

    expect(fn () => app(SshAccess::class)->add($this->owner, 'Bad', 'not-a-key'))
        ->toThrow(ValidationException::class);
});

it('assigns a dedicated address and refuses a duplicate', function () {
    $manager = app(IpManager::class);

    $manager->assign($this->site, $this->owner, ['dedicated_ip' => '203.0.113.50', 'ipv6' => '2001:db8::1']);
    expect($this->site->fresh()->dedicated_ip)->toBe('203.0.113.50');

    $other = Website::factory()->create(['user_id' => $this->owner->id]);

    expect(fn () => $manager->assign($other, $this->owner, ['dedicated_ip' => '203.0.113.50']))
        ->toThrow(ValidationException::class);
});

it('serves the openapi document and replays an idempotent call', function () {
    $this->getJson('/api/v1/openapi.json')->assertOk()->assertJsonPath('openapi', '3.1.0');

    $token = ApiToken::issue($this->admin, 'Test', [ApiToken::READ_ACCOUNTS, ApiToken::WRITE_ACCOUNTS]);
    $headers = ['Authorization' => 'Bearer '.$token['plain'], 'Idempotency-Key' => 'create-once'];

    $first = $this->postJson('/api/v1/accounts', [
        'name' => 'Once',
        'email' => 'once@example.test',
        'password' => 'Strong-pass1',
    ], $headers)->assertSuccessful();

    $second = $this->postJson('/api/v1/accounts', [
        'name' => 'Once',
        'email' => 'once@example.test',
        'password' => 'Strong-pass1',
    ], $headers)->assertSuccessful();

    expect($second->headers->get('Idempotent-Replayed'))->toBe('true')
        ->and(User::query()->where('email', 'once@example.test')->count())->toBe(1)
        ->and($first->status())->toBe($second->status());
});

it('blocks writes from a sandbox token', function () {
    $token = ApiToken::issue($this->admin, 'Sandbox', [ApiToken::WRITE_ACCOUNTS], null, [], true);

    $this->postJson('/api/v1/accounts', [
        'name' => 'Blocked',
        'email' => 'blocked@example.test',
        'password' => 'Strong-pass1',
    ], ['Authorization' => 'Bearer '.$token['plain']])->assertForbidden();
});

it('renders the advanced page', function () {
    $this->actingAs($this->owner)
        ->get('/websites/'.$this->site->id.'/advanced')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('websites/Advanced')->has('runtime')->has('deliverability'));
});

it('imports databases, cron and dns from an archive', function () {
    $root = storage_path('app/private/test-import-adv');
    File::ensureDirectoryExists($root.'/domains/imp2.test/public_html');
    file_put_contents($root.'/domains/imp2.test/public_html/index.html', 'x');
    File::ensureDirectoryExists($root.'/mysql');
    file_put_contents($root.'/mysql/shop.sql', 'CREATE TABLE t (id INT);');
    File::ensureDirectoryExists($root.'/cron');
    file_put_contents($root.'/cron/'.$this->owner->username, "0 3 * * * /usr/bin/php cron.php\n");
    File::ensureDirectoryExists($root.'/dns');
    file_put_contents($root.'/dns/imp2.test.db', "www 3600 IN A 203.0.113.99\n");

    $tar = $root.'/backup.tar';
    $archive = new PharData($tar);
    $archive->addFile($root.'/domains/imp2.test/public_html/index.html', 'domains/imp2.test/public_html/index.html');
    $archive->addFile($root.'/mysql/shop.sql', 'mysql/shop.sql');
    $archive->addFile($root.'/cron/'.$this->owner->username, 'cron/'.$this->owner->username);
    $archive->addFile($root.'/dns/imp2.test.db', 'dns/imp2.test.db');
    $archive->compress(Phar::GZ);

    $file = new UploadedFile($tar.'.gz', 'backup.tar.gz', 'application/gzip', null, true);

    $this->actingAs($this->admin)
        ->post('/admin/import', ['archive' => $file, 'account_id' => $this->owner->id])
        ->assertRedirect();

    expect(DatabaseInstance::query()->where('name', 'like', '%shop%')->exists())->toBeTrue()
        ->and(CronJob::query()->exists())->toBeTrue()
        ->and(Website::query()->where('domain', 'imp2.test')->first()?->dnsZone->records()->where('type', 'A')->exists())->toBeTrue();

    File::deleteDirectory($root);
    File::deleteDirectory(storage_path('app/private/sites/imp2.test'));
});
