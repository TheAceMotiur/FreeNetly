<?php

use App\Enums\DatabaseEngine;
use App\Enums\ResourceStatus;
use App\Enums\WebServerEngine;
use App\Models\DatabaseInstance;
use App\Models\DatabaseUser;
use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\Plan;
use App\Models\RemoteMysqlHost;
use App\Models\Server;
use App\Models\UsageSnapshot;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountPrivacy;
use App\Services\AccountTransferService;
use App\Services\Antivirus;
use App\Services\BackupArchive;
use App\Services\BandwidthGuard;
use App\Services\CpanelArchive;
use App\Services\DnsPropagation;
use App\Services\DnsZoneService;
use App\Services\EnvironmentFile;
use App\Services\ErrorPageManager;
use App\Services\GitDeploy;
use App\Services\HostResults;
use App\Services\MailMigrator;
use App\Services\MailProvisioner;
use App\Services\PhpExtensions;
use App\Services\PlanChange;
use App\Services\RedirectManager;
use App\Services\RemoteDatabase;
use App\Services\SecurityRules;
use App\Services\SitePublisher;
use App\Services\SpamQuarantine;
use App\Services\StackManager;
use App\Services\WebServerConfigGenerator;
use App\Services\WebsiteBackupService;
use App\Services\WebsiteFileService;
use App\Services\WordPressInventory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PharData;

beforeEach(function () {
    app(StackManager::class)->install();

    $this->domain = 'parity-'.fake()->unique()->numerify('####').'.test';
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->owner = User::factory()->create(['max_disk_mb' => 10240]);
    $this->site = Website::factory()->create([
        'domain' => $this->domain,
        'user_id' => $this->owner->id,
        'engine' => WebServerEngine::Nginx,
    ]);
});

afterEach(function () {
    File::deleteDirectory(storage_path('app/private/sites/'.$this->domain));
    File::deleteDirectory(storage_path('app/private/backups'));
    File::deleteDirectory(storage_path('app/private/runtime/'.$this->domain));
    File::deleteDirectory(storage_path('app/private/security'));
    File::deleteDirectory(storage_path('app/private/antivirus'));
    File::deleteDirectory(storage_path('app/private/exports'));
    File::deleteDirectory(storage_path('app/private/dns'));
    File::deleteDirectory(storage_path('app/private/mail'));
    File::deleteDirectory(storage_path('app/private/test-cpanel'));
    File::deleteDirectory(storage_path('app/private/wp-audit'));
    File::deleteDirectory(storage_path('app/private/site-publish'));
});

it('adds a redirect and writes the vhost line', function () {
    app(RedirectManager::class)->add($this->site, $this->owner, [
        'from_path' => '/old-page',
        'to_url' => 'https://'.$this->domain.'/new',
        'status_code' => 301,
    ]);

    $config = app(WebServerConfigGenerator::class)->generate($this->site->fresh());

    expect($config)
        ->toContain('location = /old-page {')
        ->toContain('return 301 https://'.$this->domain.'/new;');

    expect(fn () => app(RedirectManager::class)->add($this->site, $this->owner, [
        'from_path' => '/old-page',
        'to_url' => '/other',
    ]))->toThrow(ValidationException::class);
});

it('saves a custom error page and points the vhost at it', function () {
    app(ErrorPageManager::class)->set($this->site, $this->owner, 404, '<h1>Lost</h1>');

    $root = app(WebsiteFileService::class)->root($this->site->fresh());

    expect(file_get_contents($root.'/errors/404.html'))->toContain('Lost')
        ->and(app(WebServerConfigGenerator::class)->generate($this->site->fresh()))
        ->toContain('error_page 404 /errors/404.html;');

    expect(fn () => app(ErrorPageManager::class)->set($this->site, $this->owner, 418, 'tea'))
        ->toThrow(ValidationException::class);
});

it('restores one file from a backup archive', function () {
    app(WebsiteFileService::class)->write($this->site, 'index.html', 'first');
    app(WebsiteFileService::class)->write($this->site, 'css/app.css', 'body{}');

    $backup = app(WebsiteBackupService::class)->create($this->site, $this->owner);
    $root = app(WebsiteFileService::class)->root($this->site->fresh());
    unlink($root.'/index.html');

    $archive = app(BackupArchive::class);

    expect($archive->entries($backup))->not->toBeEmpty()
        ->and($archive->restore($backup, 'index.html'))->toBe(1)
        ->and(file_get_contents($root.'/index.html'))->toBe('first');

    expect(fn () => $archive->restore($backup, '../etc/passwd'))->toThrow(ValidationException::class);
});

it('allows a remote database host and narrows the privileges', function () {
    $database = DatabaseInstance::query()->create([
        'user_id' => $this->owner->id,
        'name' => 'parity_db',
        'engine' => DatabaseEngine::Mysql,
        'username' => 'parity_user',
        'password' => 'Strong-pass1',
        'charset' => 'utf8mb4',
        'status' => ResourceStatus::Active,
    ]);

    $user = DatabaseUser::query()->create([
        'database_id' => $database->id,
        'username' => 'parity_user',
        'host' => 'localhost',
        'privileges' => ['SELECT'],
        'password' => 'Strong-pass1',
    ]);

    $task = app(RemoteDatabase::class)->allow($this->owner, '203.0.113.10', 'office');
    $sql = sqlFileOf($task->command);

    expect($task->command)->toContain('ufw allow from')
        ->and($task->command)->toContain('mysql <')
        ->and($task->command)->not->toContain('GRANT SELECT')
        ->and($task->command)->not->toContain('Strong-pass1')
        ->and($sql)->toContain('GRANT SELECT')
        ->and(RemoteMysqlHost::query()->count())->toBe(1);

    expect(fn () => app(RemoteDatabase::class)->allow($this->owner, 'not-an-ip'))->toThrow(ValidationException::class);

    $updated = app(RemoteDatabase::class)->privileges($user, $this->owner, ['select', 'insert', 'bogus']);
    $latest = HostTask::query()->latest('id')->firstOrFail();

    expect($updated->privileges)->toBe(['SELECT', 'INSERT'])
        ->and(sqlFileOf((string) $latest->command))->toContain('REVOKE ALL PRIVILEGES');
});

it('builds an imapsync command and stores the result', function () {
    $mailbox = MailAccount::query()->create([
        'user_id' => $this->owner->id,
        'email' => 'me@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 500,
        'password' => 'Strong-pass1',
        'status' => ResourceStatus::Active,
    ]);

    $result = app(MailMigrator::class)->start($this->owner, $mailbox, [
        'source_host' => 'mail.old-host.test',
        'source_port' => 993,
        'source_user' => 'me@old-host.test',
        'source_password' => 'old-secret',
    ]);

    expect($result['task']->command)->toContain('imapsync')
        ->and($result['task']->command)->toContain('--host1')
        ->and($result['migration']->status)->toBe('queued');

    $done = app(MailMigrator::class)->record($result['migration'], 42, 'Copied 42 messages.');

    expect($done->messages)->toBe(42)
        ->and($done->status)->toBe('done')
        ->and($done->finished_at)->not->toBeNull();
});

it('reads a cpanel archive and lists its sites', function () {
    $root = storage_path('app/private/test-cpanel');
    File::ensureDirectoryExists($root.'/cp/'.$this->domain.'/homedir/public_html');
    file_put_contents($root.'/cp/'.$this->domain.'/homedir/public_html/index.php', '<?php');
    File::ensureDirectoryExists($root.'/mysql');
    file_put_contents($root.'/mysql/shop.sql', 'CREATE TABLE t (id INT);');
    File::ensureDirectoryExists($root.'/mail/'.$this->domain.'/me');

    $tar = $root.'/backup.tar';
    $archive = new PharData($tar);
    $archive->addFile($root.'/cp/'.$this->domain.'/homedir/public_html/index.php', 'cp/'.$this->domain.'/homedir/public_html/index.php');
    $archive->addFile($root.'/mysql/shop.sql', 'mysql/shop.sql');
    $archive->addFile($root.'/cp/'.$this->domain.'/homedir/public_html/index.php', 'mail/'.$this->domain.'/me/inbox');

    $manifest = app(CpanelArchive::class)->inspect($tar);

    expect($manifest['available'])->toBeTrue()
        ->and($manifest['domains'])->toContain($this->domain)
        ->and($manifest['databases'])->toContain('shop')
        ->and($manifest['mailboxes'])->toBeGreaterThan(0);
});

it('holds mail over the score and releases it', function () {
    $mailbox = MailAccount::query()->create([
        'user_id' => $this->owner->id,
        'email' => 'spam@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 500,
        'password' => 'Strong-pass1',
        'spam_filter' => true,
        'status' => ResourceStatus::Active,
    ]);

    $quarantine = app(SpamQuarantine::class);

    expect($quarantine->hold($mailbox, ['score' => 2, 'sender' => 'a@b.test']))->toBeNull()
        ->and($quarantine->hold($mailbox, ['score' => 9, 'sender' => 'a@b.test', 'subject' => 'Win']))->not->toBeNull();

    $item = $quarantine->held($mailbox->fresh())->firstOrFail();
    $task = $quarantine->release($item, $this->owner);

    expect($task->command)->toContain('sa-learn --ham')
        ->and($item->fresh()->status)->toBe('released')
        ->and($quarantine->payload($mailbox->fresh()))->toBe([]);

    expect(fn () => $quarantine->setThreshold($mailbox, $this->owner, 40))->toThrow(ValidationException::class);
});

it('scans a site and reads the clamav summary', function () {
    app(WebsiteFileService::class)->write($this->site, 'index.html', 'x');

    $result = app(Antivirus::class)->scanSite($this->site, $this->owner);

    expect($result['task']->command)->toContain('clamscan')
        ->and($result['scan']->status)->toBe('queued');

    $scan = app(Antivirus::class)->record($result['scan'], "Infected files: 2\n/tmp/x FOUND");

    expect($scan->infected)->toBe(2)
        ->and($scan->status)->toBe('done');
});

it('sets php extensions and writes the ini file', function () {
    $result = app(PhpExtensions::class)->set($this->site, $this->owner, ['gd', 'intl', 'redis']);

    expect($result['task']->command)->toContain('phpenmod')
        ->and($this->site->fresh()->php_extensions)->toBe(['gd', 'intl', 'redis'])
        ->and(file_get_contents(app(PhpExtensions::class)->iniPath($this->site->fresh())))
        ->toContain('extension=gd.so');

    $second = app(PhpExtensions::class)->set($this->site->fresh(), $this->owner, ['gd']);

    expect($second['disabled'])->toBe(['intl', 'redis'])
        ->and($second['task']->command)->toContain('phpdismod');
});

it('audits wordpress versions and reports the updates', function () {
    $audit = app(WordPressInventory::class)->queue($this->site, $this->owner);

    expect(HostTask::query()->where('kind', 'wordpress')->exists())->toBeTrue();

    app(WordPressInventory::class)->record($this->site->fresh(), [
        'core_version' => '6.5',
        'core_update' => true,
        'plugins' => [
            ['name' => 'akismet', 'version' => '5.0', 'update' => 'available', 'update_version' => '5.1'],
            ['name' => 'seo', 'version' => '2.0', 'update' => 'none'],
        ],
    ]);

    $summary = app(WordPressInventory::class)->summary($this->owner);

    expect($summary['sites'])->toBe(1)
        ->and($summary['outdated'])->toBe(1)
        ->and($summary['plugins'])->toBe(2)
        ->and($summary['rows'][0]['issues'])->toHaveCount(2);

    expect($audit->status)->toBe('queued');
});

it('caps the traffic of an account that passed its plan', function () {
    $this->owner->forceFill(['max_bandwidth_mb' => 1000])->save();

    UsageSnapshot::query()->create([
        'user_id' => $this->owner->id,
        'website_id' => $this->site->id,
        'captured_on' => now()->toDateString(),
        'visits' => 10,
        'bandwidth_mb' => 1200,
        'cumulative_mb' => 1200,
        'disk_mb' => 1,
    ]);

    $guard = app(BandwidthGuard::class);

    expect($guard->state($this->owner)['throttled'])->toBeTrue()
        ->and($guard->apply($this->owner)['capped'])->toBe(1)
        ->and($this->site->fresh()->throttle_kbps)->toBe(512)
        ->and(app(WebServerConfigGenerator::class)->generate($this->site->fresh()))->toContain('limit_rate 512k;')
        ->and($guard->series($this->owner))->toHaveCount(1);

    expect($guard->release($this->owner)['released'])->toBe(1)
        ->and($this->site->fresh()->throttle_kbps)->toBeNull();
});

it('saves the env file and masks the secrets', function () {
    $task = app(EnvironmentFile::class)->save($this->site, $this->owner, [
        'APP_KEY' => 'base64:secret',
        'APP_ENV' => 'production',
    ]);

    $rows = collect(app(EnvironmentFile::class)->payload($this->site->fresh()));
    $key = $rows->firstWhere('key', 'APP_KEY');

    expect($task->command)->toContain('install -m 640')
        ->and($key['value'])->toBe(EnvironmentFile::MASK)
        ->and($key['secret'])->toBeTrue()
        ->and(app(EnvironmentFile::class)->render($this->site->fresh()))->toContain('APP_KEY=base64:secret')
        ->and(collect(app(EnvironmentFile::class)->payload($this->site->fresh()))->firstWhere('key', 'APP_ENV')['value'])
        ->toBe('production');

    expect(fn () => app(EnvironmentFile::class)->save($this->site, $this->owner, ['bad key' => 'x']))
        ->toThrow(ValidationException::class);
});

it('checks dns propagation and uses the zone ttl', function () {
    $zone = app(DnsZoneService::class)->ensure($this->site);
    app(DnsZoneService::class)->setTtl($zone, 600);

    $zone->records()->create(['name' => '@', 'type' => 'A', 'content' => '203.0.113.9', 'ttl' => 600]);

    $check = app(DnsPropagation::class)->check($zone->fresh(), function (string $domain, int $type): array {
        return $type === DNS_A ? [['ip' => '203.0.113.9']] : [];
    });

    expect($check['available'])->toBeTrue()
        ->and($check['missing'])->toContain('MX @ -> mail.'.$this->domain)
        ->and(app(DnsZoneService::class)->render($zone->fresh()))->toContain('$TTL 600');
});

it('changes a plan with a prorated invoice', function () {
    $old = Plan::query()->create(['name' => 'Small', 'max_websites' => 1, 'price_cents' => 0]);
    $new = Plan::query()->create(['name' => 'Large', 'max_websites' => 5, 'price_cents' => 2000]);

    $this->owner->forceFill(['plan_id' => $old->id])->save();

    $result = app(PlanChange::class)->change($this->owner, $this->owner->fresh(), $new, 15);

    expect($result['amount_cents'])->toBe(1000)
        ->and($result['invoice']?->amount_cents)->toBe(1000)
        ->and($this->owner->fresh()->plan_id)->toBe($new->id);

    $small = Plan::query()->create(['name' => 'Tiny', 'max_websites' => 0, 'price_cents' => 0]);

    expect(app(PlanChange::class)->change($this->owner, $this->owner->fresh(), $small)['over'])->toContain('websites');
});

it('limits wp-admin and writes the fail2ban jail', function () {
    $rules = app(SecurityRules::class);

    $task = $rules->setAdminAllowList($this->site, $this->owner, ['203.0.113.10']);

    expect($task->command)->toContain('nginx -t')
        ->and(app(WebServerConfigGenerator::class)->generate($this->site->fresh()))
        ->toContain('include /etc/nginx/snippets/'.$this->domain.'-admin.conf;');

    expect(file_get_contents($rules->allowListPath($this->site->fresh())))
        ->toContain('allow 203.0.113.10;')
        ->toContain('deny all;');

    $jail = $rules->fail2ban($this->admin, $this->owner, ['maxretry' => 3, 'bantime' => 7200]);

    expect($jail->command)->toContain('fail2ban-client reload');

    $apache = $this->site->fresh();
    $apache->forceFill(['engine' => WebServerEngine::Apache])->save();
    $rules->setModSecurity($apache, $this->owner, true);

    expect(app(WebServerConfigGenerator::class)->generate($apache->fresh()))->toContain('SecRuleEngine On');
});

it('moves an account to another server and completes the move', function () {
    $target = Server::query()->create(['name' => 'Second', 'hostname' => 'second.test']);

    DatabaseInstance::query()->create([
        'user_id' => $this->owner->id,
        'name' => 'move_db',
        'engine' => DatabaseEngine::Mysql,
        'username' => 'move_user',
        'password' => 'Strong-pass1',
        'charset' => 'utf8mb4',
        'status' => ResourceStatus::Active,
    ]);

    $result = app(AccountTransferService::class)->start($this->admin, $this->owner, $target);

    expect($result['task']->command)->toContain('rsync -a --delete')
        ->and($result['task']->command)->toContain('mysqldump')
        ->and($result['transfer']->status)->toBe('queued')
        ->and($result['transfer']->manifest['domains'])->toContain($this->domain);

    $done = app(AccountTransferService::class)->complete($result['transfer'], $this->admin);

    expect($done->status)->toBe('done')
        ->and($this->owner->fresh()->server_id)->toBe($target->id);

    expect(fn () => app(AccountTransferService::class)->start($this->owner, $this->owner, $target))
        ->toThrow(ValidationException::class);
});

it('exports one account and erases it on request', function () {
    app(WebsiteFileService::class)->write($this->site, 'index.html', 'x');

    $export = app(AccountPrivacy::class)->export($this->owner);

    expect(is_file($export['path']))->toBeTrue()
        ->and($export['counts']['websites'])->toBe(1);

    $json = json_decode((string) file_get_contents($export['path']), true);

    expect($json['account']['email'])->toBe($this->owner->email)
        ->and($json)->not->toHaveKey('password');

    $erased = app(AccountPrivacy::class)->erase($this->admin, $this->owner);

    expect($erased['rows']['websites'])->toBe(1)
        ->and(User::query()->whereKey($this->owner->id)->exists())->toBeFalse();
});

it('serves the parity, bandwidth and quarantine answers over http', function () {
    $mailbox = MailAccount::query()->create([
        'user_id' => $this->owner->id,
        'email' => 'http@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 100,
        'password' => 'Strong-pass1',
        'spam_filter' => true,
        'status' => ResourceStatus::Active,
    ]);

    $this->actingAs($this->owner)
        ->get('/websites/'.$this->site->id.'/parity')
        ->assertOk()
        ->assertJsonPath('phpExtensions', []);

    $this->actingAs($this->owner)
        ->get('/mail/'.$mailbox->id.'/quarantine')
        ->assertOk()
        ->assertJsonPath('threshold', 5);

    $this->actingAs($this->owner)
        ->get('/account/bandwidth')
        ->assertOk()
        ->assertJsonStructure(['state' => ['used_mb', 'limit_mb', 'percent', 'throttled'], 'series']);

    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/redirects', [
            'from_path' => '/promo',
            'to_url' => 'https://'.$this->domain.'/sale',
        ])
        ->assertRedirect();

    expect($this->site->fresh()->redirects()->count())->toBe(1);
});

it('refuses a foreign site and a foreign mailbox', function () {
    $stranger = User::factory()->create();
    $mailbox = MailAccount::query()->create([
        'user_id' => $this->owner->id,
        'email' => 'private@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 100,
        'password' => 'Strong-pass1',
        'status' => ResourceStatus::Active,
    ]);

    $this->actingAs($stranger)->get('/websites/'.$this->site->id.'/parity')->assertForbidden();
    $this->actingAs($stranger)->get('/mail/'.$mailbox->id.'/quarantine')->assertForbidden();
});

it('starts a new zone from the DNS template of the plan', function () {
    $plan = Plan::query()->create([
        'name' => 'Template '.Str::upper(Str::random(4)),
        'dns_template' => [
            ['name' => '@', 'type' => 'A', 'content' => '{{ip}}'],
            ['name' => 'www', 'type' => 'CNAME', 'content' => '{{domain}}'],
            ['name' => 'mail', 'type' => 'MX', 'content' => 'mail.{{domain}}', 'priority' => 5],
        ],
    ]);

    $this->owner->forceFill(['plan_id' => $plan->id])->save();

    $site = Website::factory()->create([
        'domain' => 'tpl-'.fake()->unique()->numerify('####').'.test',
        'user_id' => $this->owner->id,
        'engine' => WebServerEngine::Nginx,
    ]);

    $zone = app(DnsZoneService::class)->ensure($site);

    expect($zone->records()->count())->toBe(3)
        ->and($zone->records()->where('type', 'CNAME')->value('content'))->toBe($site->domain)
        ->and($zone->records()->where('type', 'MX')->value('priority'))->toBe(5);
});

it('holds a spam message it reads from the mailbox folder', function () {
    $mailbox = MailAccount::query()->create([
        'user_id' => $this->owner->id,
        'email' => 'held@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 500,
        'password' => 'Strong-pass1',
        'status' => ResourceStatus::Active,
    ]);
    $mailbox->forceFill(['spam_filter' => true, 'spam_score' => 5])->save();

    $quarantine = app(SpamQuarantine::class);
    $directory = $quarantine->directory($mailbox);
    File::ensureDirectoryExists($directory, 0750);
    File::put($directory.'/one.eml', "From: spam@bad.test\nSubject: You win\nX-Spam-Score: 7.4\n\nbody\n");

    expect($quarantine->intake($mailbox))->toBe(1)
        ->and($quarantine->held($mailbox))->toHaveCount(1)
        ->and($quarantine->intake($mailbox))->toBe(0);
});

it('writes the mailbox quota and the strictest spam score', function () {
    $mailbox = MailAccount::query()->create([
        'user_id' => $this->owner->id,
        'email' => 'quota@'.$this->domain,
        'domain' => $this->domain,
        'quota_mb' => 500,
        'password' => 'Strong-pass1',
        'status' => ResourceStatus::Active,
    ]);
    $mailbox->forceFill(['spam_filter' => true, 'spam_score' => 3])->save();

    $lines = app(MailProvisioner::class)->lines($this->owner);

    expect($lines['dovecot'])->toContain('userdb_quota_rule=*:storage=500M')
        ->and($lines['spam_score'])->toBe(3.0);
});

it('stores the WordPress report of a finished host task', function () {
    $audit = app(WordPressInventory::class)->queue($this->site, $this->owner);
    $directory = storage_path('app/private/wp-audit');
    File::ensureDirectoryExists($directory, 0750);
    File::put($directory.'/'.$this->site->id.'.json', "6.6.2\n".json_encode([
        ['name' => 'akismet', 'status' => 'active', 'version' => '5.0', 'update' => 'available'],
    ]));

    $task = HostTask::query()->latest('id')->firstOrFail();
    $task->update(['status' => 'done']);

    $result = app(HostResults::class)->ingest($task->fresh());
    $audit->refresh();

    expect($result['stored'])->toBeTrue()
        ->and($audit->status)->toBe('done')
        ->and($audit->core_version)->toBe('6.6.2')
        ->and($audit->issues[0])->toContain('akismet');
});

it('shows the hosting settings page and the quarantine page', function () {
    $this->actingAs($this->owner)->get('/websites/'.$this->site->id.'/hosting')->assertOk();
    $this->actingAs($this->owner)->get('/mail/quarantine')->assertOk();
});

it('queues the host files of one site and switches a git branch', function () {
    $result = app(SitePublisher::class)->apply($this->site, $this->owner);

    expect($result['status'])->toBe('pending')
        ->and($result['files'])->not->toBeEmpty()
        ->and($result['task']->kind)->toBe('web');

    $this->site->update(['git_repo' => 'https://example.test/repo.git', 'git_branch' => 'main']);

    $task = app(GitDeploy::class)->switchBranch($this->site, $this->owner, 'release');

    expect($this->site->fresh()->git_branch)->toBe('release')
        ->and($task->command)->toContain('origin/release');
});

/**
 * Read the SQL file a database task runs, so a test can check the statement
 * without the password ever being part of the command.
 */
function sqlFileOf(string $command): string
{
    if (preg_match('#mysql <\s+"?([^"\s]+\.sql)#', $command, $match) !== 1) {
        return '';
    }

    return is_file($match[1]) ? (string) file_get_contents($match[1]) : '';
}
