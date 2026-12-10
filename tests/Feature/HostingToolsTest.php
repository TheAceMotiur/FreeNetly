<?php

use App\Models\ApiRequestLog;
use App\Models\ApiToken;
use App\Models\AppInstall;
use App\Models\CronJob;
use App\Models\DatabaseInstance;
use App\Models\DnsRecord;
use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\SslCertificate;
use App\Models\UsageSnapshot;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountBundleService;
use App\Services\AccountService;
use App\Services\CronJobService;
use App\Services\DnsZoneService;
use App\Services\HostTaskService;
use App\Services\MailProvisioner;
use App\Services\StackManager;
use App\Services\Totp;
use App\Services\TwoFactorService;
use App\Services\UsageCollector;
use App\Services\WebsiteFileService;
use App\Services\WhmcsModule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use ZipArchive;

beforeEach(function () {
    app(StackManager::class)->install();

    $this->domain = 'tools-'.fake()->unique()->numerify('####').'.test';
    $this->owner = User::factory()->create();
    $this->site = Website::factory()->create(['domain' => $this->domain, 'user_id' => $this->owner->id]);
});

afterEach(function () {
    File::deleteDirectory(storage_path('app/private/sites/'.$this->domain));
    File::deleteDirectory(storage_path('app/private/mail/'.$this->owner->username));
    File::deleteDirectory(storage_path('app/private/mail/dkim'));
    File::deleteDirectory(storage_path('app/private/test-logs'));
    File::delete(storage_path('app/private/dns/'.$this->domain.'.zone'));
    File::delete(storage_path('app/private/cron/'.$this->owner->username.'.cron'));
});

it('makes a zone with the records a site needs', function () {
    $zone = app(DnsZoneService::class)->ensure($this->site);

    expect($zone->domain)->toBe($this->domain)
        ->and($zone->nameserver1)->not->toBeNull()
        ->and($zone->records)->toHaveCount(6)
        ->and($zone->records->pluck('type')->all())->toContain('A', 'CNAME', 'MX', 'TXT');

    $rendered = app(DnsZoneService::class)->render($zone);

    expect($rendered)->toContain('$TTL 3600')
        ->and($rendered)->toContain('IN MX')
        ->and($rendered)->toContain('v=spf1');
});

it('adds, edits and deletes a dns record from the tools page', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/dns', [
            'name' => 'shop',
            'type' => 'A',
            'content' => '203.0.113.10',
            'ttl' => '600',
        ])
        ->assertRedirect();

    $record = DnsRecord::query()->where('name', 'shop')->sole();
    expect($record->ttl)->toBe(600);

    $this->actingAs($this->owner)
        ->put('/websites/'.$this->site->id.'/dns/'.$record->id, [
            'name' => 'shop',
            'type' => 'A',
            'content' => '203.0.113.11',
            'ttl' => '3600',
        ])
        ->assertRedirect();

    expect($record->fresh()->content)->toBe('203.0.113.11');

    $this->actingAs($this->owner)
        ->delete('/websites/'.$this->site->id.'/dns/'.$record->id)
        ->assertRedirect();

    expect(DnsRecord::query()->whereKey($record->id)->exists())->toBeFalse();
});

it('queues a host task when the zone is published', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/dns/publish')
        ->assertRedirect();

    $task = HostTask::query()->where('kind', 'dns')->sole();

    expect($task->status)->toBe('pending')
        ->and($task->command)->toContain('rndc reload')
        ->and(file_exists(storage_path('app/private/dns/'.$this->domain.'.zone')))->toBeTrue();
});

it('keeps a host task pending when host apply is off', function () {
    config(['panel.installer.apply_to_host' => false]);

    $task = app(HostTaskService::class)->queue($this->owner, 'dns', 'Test', 'echo test');
    $result = app(HostTaskService::class)->run($task);

    expect($result->status)->toBe('pending')
        ->and($result->output)->toContain('turned off');
});

it('writes, reads and deletes files inside the site root', function () {
    $files = app(WebsiteFileService::class);

    $files->write($this->site, 'index.php', '<?php echo "hi";');
    expect($files->read($this->site, 'index.php'))->toContain('hi');

    $listing = $files->listing($this->site);
    expect(array_column($listing['entries'], 'name'))->toContain('index.php');

    $files->delete($this->site, 'index.php');
    expect(file_exists($files->root($this->site).'/index.php'))->toBeFalse();
});

it('blocks a file path that leaves the site root', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/files/write', [
            'path' => '../outside.txt',
            'content' => 'no',
        ])
        ->assertSessionHasErrors('path');

    expect(file_exists(storage_path('app/private/outside.txt')))->toBeFalse();
});

it('uploads a file through the file manager', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/files/upload', [
            'directory' => '',
            'file' => UploadedFile::fake()->createWithContent('robots.txt', "User-agent: *\n"),
        ])
        ->assertRedirect();

    expect(app(WebsiteFileService::class)->root($this->site))->toBeDirectory()
        ->and(file_exists(app(WebsiteFileService::class)->root($this->site).'/robots.txt'))->toBeTrue();
});

it('makes mail maps for a mailbox', function () {
    $mailbox = MailAccount::factory()->create([
        'user_id' => $this->owner->id,
        'email' => 'info@'.$this->domain,
        'domain' => $this->domain,
        'password' => 'mail-pass-1',
    ]);

    $lines = app(MailProvisioner::class)->lines($this->owner);

    expect($lines['virtual'])->toContain($mailbox->email)
        ->and($lines['dovecot'])->toContain($mailbox->email);

    $task = app(MailProvisioner::class)->apply($this->owner);

    expect($task->kind)->toBe('mail')
        ->and($task->command)->toContain('postmap');
});

it('queues a certificate request', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/ssl')
        ->assertRedirect();

    expect(SslCertificate::query()->where('website_id', $this->site->id)->value('status'))->toBe('queued')
        ->and(HostTask::query()->where('kind', 'ssl')->exists())->toBeTrue();
});

it('checks a cron schedule and writes the crontab', function () {
    $cron = app(CronJobService::class);

    expect($cron->validSchedule('0 3 * * *'))->toBeTrue()
        ->and($cron->validSchedule('*/5 * * * *'))->toBeTrue()
        ->and($cron->validSchedule('61 * * * *'))->toBeFalse()
        ->and($cron->validSchedule('* * *'))->toBeFalse();

    CronJob::query()->create([
        'user_id' => $this->owner->id,
        'website_id' => $this->site->id,
        'label' => 'Nightly',
        'schedule' => '0 3 * * *',
        'command' => '/usr/bin/php cron.php',
        'enabled' => true,
    ]);

    $task = $cron->apply($this->owner);

    expect($task->command)->toContain('crontab')
        ->and(file_get_contents(storage_path('app/private/cron/'.$this->owner->username.'.cron')))
        ->toContain('0 3 * * * /bin/sh -c')
        ->toContain('/usr/bin/php cron.php')
        ->toContain('.panel-cron/results')
        ->toContain('# Nightly');
});

it('rejects a cron job with a bad schedule', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/cron', [
            'label' => 'Bad',
            'schedule' => 'every minute',
            'command' => 'true',
        ])
        ->assertSessionHasErrors('schedule');
});

it('parses access logs and stores daily usage', function () {
    config(['panel.usage.access_logs' => storage_path('app/private/test-logs')]);
    File::ensureDirectoryExists(storage_path('app/private/test-logs'));

    file_put_contents(
        storage_path('app/private/test-logs/'.$this->domain.'.access.log'),
        "127.0.0.1 - - [01/Dec/2026:10:00:00 +0000] \"GET / HTTP/1.1\" 200 2048 \"-\" \"curl/8\"\n"
        ."127.0.0.1 - - [01/Dec/2026:10:01:00 +0000] \"GET /about HTTP/1.1\" 200 1024 \"-\" \"curl/8\"\n"
        ."broken line\n",
    );

    $collector = app(UsageCollector::class);
    expect($collector->parseLine('127.0.0.1 - - [x] "GET / HTTP/1.1" 404 512'))->toMatchArray(['status' => 404, 'bytes' => 512]);

    $collector->collect();

    $row = UsageSnapshot::query()->where('website_id', $this->site->id)->sole();

    expect($row->visits)->toBe(2)
        ->and($row->bandwidth_mb)->toBe(1);
});

it('turns on two-factor and then asks for a code at sign-in', function () {
    $user = User::factory()->create(['email' => 'two@example.com', 'password' => 'secret-pass-1']);
    $twoFactor = app(TwoFactorService::class);

    $setup = $twoFactor->begin($user);
    $twoFactor->confirm($user, app(Totp::class)->code($setup['secret']));

    expect($user->fresh()->hasTwoFactor())->toBeTrue();

    $this->post('/login', ['email' => 'two@example.com', 'password' => 'secret-pass-1'])
        ->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();

    $this->post('/login/two-factor', ['code' => app(Totp::class)->code($setup['secret'])])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user->fresh());
});

it('accepts a recovery code one time', function () {
    $user = User::factory()->create(['email' => 'recover@example.com', 'password' => 'secret-pass-1']);
    $twoFactor = app(TwoFactorService::class);

    $setup = $twoFactor->begin($user);
    $twoFactor->confirm($user, app(Totp::class)->code($setup['secret']));

    expect($twoFactor->verify($user->fresh(), $setup['recovery_codes'][0]))->toBeTrue()
        ->and($twoFactor->verify($user->fresh(), $setup['recovery_codes'][0]))->toBeFalse();
});

it('stops a token from another ip address', function () {
    $token = ApiToken::issue($this->owner, 'WHM', [ApiToken::READ_ACCOUNTS], null, ['203.0.113.9']);

    $this->getJson('/api/v1/ping', ['Authorization' => 'Bearer '.$token['plain']])
        ->assertForbidden()
        ->assertJsonPath('message', 'This token does not allow this IP address.');

    $token['token']->update(['allowed_ips' => null]);

    $this->getJson('/api/v1/ping', ['Authorization' => 'Bearer '.$token['plain']])->assertOk();
});

it('logs every api call', function () {
    $token = ApiToken::issue($this->owner, 'Logger', [ApiToken::READ_ACCOUNTS]);

    $this->getJson('/api/v1/ping', ['Authorization' => 'Bearer '.$token['plain']])->assertOk();

    $log = ApiRequestLog::query()->sole();

    expect($log->path)->toBe('/api/v1/ping')
        ->and($log->status)->toBe(200)
        ->and($log->api_token_id)->toBe($token['token']->id);
});

it('builds the whmcs module zip', function () {
    $path = app(WhmcsModule::class)->build();
    $zip = new ZipArchive;

    expect($zip->open($path))->toBeTrue();

    $code = $zip->getFromName('modules/servers/freenetly/freenetly.php');
    $zip->close();

    expect($code)->toBeString()
        ->and($code)->toContain('freenetly_CreateAccount')
        ->and($code)->toContain('/json-api/')
        ->and(token_get_all('<?php '.substr((string) $code, 5)))->not->toBeEmpty();

    @unlink($path);
});

it('exports an account and imports it again', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    app(WebsiteFileService::class)->write($this->site, 'index.html', '<h1>Hello</h1>');

    $path = app(AccountBundleService::class)->export($this->owner);
    expect(is_file($path))->toBeTrue();

    app(AccountService::class)->delete($admin, $this->owner, true);
    expect(User::query()->where('email', $this->owner->email)->exists())->toBeFalse();

    $this->actingAs($admin)
        ->post('/admin/users/import', [
            'bundle' => new UploadedFile($path, 'bundle.zip', 'application/zip', null, true),
        ])
        ->assertRedirect();

    $imported = User::query()->where('email', $this->owner->email)->sole();

    expect($imported->websites()->where('domain', $this->domain)->exists())->toBeTrue();

    @unlink($path);
});

it('shows reseller branding on the login page of its domain', function () {
    User::factory()->create([
        'role' => 'reseller',
        'panel_domain' => 'panel.resa.test',
        'company_name' => 'Rita Hosting',
    ]);

    $this->get('http://panel.resa.test/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/Login')
            ->where('branding.company', 'Rita Hosting'));
});

it('saves reseller settings', function () {
    $reseller = User::factory()->create(['role' => 'reseller']);

    $this->actingAs($reseller)
        ->put('/reseller/settings', [
            'company_name' => 'Rita Hosting',
            'support_email' => 'help@rita.test',
            'brand_color' => '#0f766e',
            'panel_domain' => 'panel.rita.test',
            'ns1' => 'ns1.rita.test',
            'ns2' => 'ns2.rita.test',
        ])
        ->assertRedirect();

    $fresh = $reseller->fresh();

    expect($fresh->company_name)->toBe('Rita Hosting')
        ->and($fresh->ns1)->toBe('ns1.rita.test')
        ->and($fresh->branding()['company'])->toBe('Rita Hosting');
});

it('installs an app with a new database and a queued task', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/apps', ['app' => 'wordpress'])
        ->assertRedirect();

    $install = AppInstall::query()->sole();

    expect($install->app)->toBe('wordpress')
        ->and($install->status)->toBe('queued')
        ->and(DatabaseInstance::query()->whereKey($install->database_id)->exists())->toBeTrue()
        ->and(HostTask::query()->where('kind', 'app')->exists())->toBeTrue();
});

it('opens the tools page for the owner and blocks another account', function () {
    $this->actingAs($this->owner)
        ->get('/websites/'.$this->site->id.'/tools')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('websites/Tools')
            ->has('dns.records')
            ->has('files.entries')
            ->has('appTypes'));

    $other = User::factory()->create();
    $this->actingAs($other)->get('/websites/'.$this->site->id.'/tools')->assertForbidden();
});
