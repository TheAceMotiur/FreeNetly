<?php

use App\Models\AppInstall;
use App\Models\HostTask;
use App\Models\Plan;
use App\Models\Server;
use App\Models\SslCertificate;
use App\Models\UsageSnapshot;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountLimits;
use App\Services\AccountService;
use App\Services\CertificateInspector;
use App\Services\HostTaskService;
use App\Services\HostWorker;
use App\Services\SslService;
use App\Services\StackManager;
use App\Services\UsageCollector;
use App\Services\WebsiteFileService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(StackManager::class)->install();

    $this->domain = 'platform-'.fake()->unique()->numerify('####').'.test';
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->owner = User::factory()->create();
    $this->site = Website::factory()->create(['domain' => $this->domain, 'user_id' => $this->owner->id]);
});

afterEach(function () {
    Carbon::setTestNow();

    File::deleteDirectory(storage_path('app/private/sites/'.$this->domain));
    File::deleteDirectory(storage_path('app/private/test-ssl'));
    File::deleteDirectory(storage_path('app/private/test-logs'));
});

/**
 * Write a real self-signed certificate, so the panel reads a real file.
 */
function writeTestCertificate(string $directory, string $domain): bool
{
    if (! function_exists('openssl_csr_new')) {
        return false;
    }

    $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $key = openssl_pkey_new($options);

    if ($key === false) {
        foreach ([getenv('OPENSSL_CONF') ?: null, 'C:/php/extras/ssl/openssl.cnf', '/etc/ssl/openssl.cnf'] as $config) {
            if ($config === null || ! is_file($config)) {
                continue;
            }

            $options['config'] = $config;
            $key = openssl_pkey_new($options);

            if ($key !== false) {
                break;
            }
        }
    }

    if ($key === false) {
        return false;
    }

    $signingRequest = openssl_csr_new(['commonName' => $domain], $key, $options);

    if ($signingRequest === false) {
        return false;
    }

    $certificate = openssl_csr_sign($signingRequest, null, $key, 90, $options);

    if ($certificate === false || ! openssl_x509_export($certificate, $pem)) {
        return false;
    }

    File::ensureDirectoryExists($directory.'/'.$domain);
    file_put_contents($directory.'/'.$domain.'/fullchain.pem', $pem);

    return true;
}

it('reads a certificate file and marks the certificate issued', function () {
    $directory = storage_path('app/private/test-ssl');

    if (! writeTestCertificate($directory, $this->domain)) {
        $this->markTestSkipped('OpenSSL cannot make a test certificate here.');
    }

    config(['panel.ssl.directory' => $directory]);

    $certificate = app(CertificateInspector::class)->sync($this->site);

    expect($certificate->status)->toBe('issued')
        ->and($certificate->expires_at)->not->toBeNull()
        ->and($certificate->issued_at)->not->toBeNull()
        ->and($certificate->cert_path)->toContain($this->domain.'/fullchain.pem');
});

it('keeps the certificate state when no file exists', function () {
    config(['panel.ssl.directory' => storage_path('app/private/test-ssl')]);

    $certificate = app(CertificateInspector::class)->sync($this->site);

    expect($certificate->status)->toBe('none')
        ->and($certificate->expires_at)->toBeNull();
});

it('renews a certificate that is inside the renewal window', function () {
    SslCertificate::query()->create([
        'website_id' => $this->site->id,
        'status' => 'issued',
        'expires_at' => now()->addDays(10),
    ]);

    $this->artisan('panel:renew-certificates')->assertSuccessful();
    $this->artisan('panel:renew-certificates')->assertSuccessful();

    expect(HostTask::query()->where('website_id', $this->site->id)->where('kind', 'ssl')->count())->toBe(1)
        ->and(app(SslService::class)->due())->toHaveCount(0);
});

it('stores the traffic of each day and sums the month', function () {
    config(['panel.usage.access_logs' => storage_path('app/private/test-logs')]);
    File::ensureDirectoryExists(storage_path('app/private/test-logs'));

    $path = storage_path('app/private/test-logs/'.$this->domain.'.access.log');
    $line = static fn (int $bytes): string => '127.0.0.1 - - [01/Dec/2026:10:00:00 +0000] "GET / HTTP/1.1" 200 '.$bytes.' "-" "curl/8"'."\n";

    Carbon::setTestNow('2026-12-01 12:00:00');
    file_put_contents($path, $line(1048576));

    $collector = app(UsageCollector::class);
    $collector->collect();

    Carbon::setTestNow('2026-12-02 12:00:00');
    file_put_contents($path, $line(1048576).$line(2097152));
    $collector->collect();

    $rows = UsageSnapshot::query()
        ->where('website_id', $this->site->id)
        ->orderBy('captured_on')
        ->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->bandwidth_mb)->toBe(1)
        ->and($rows[1]->cumulative_mb)->toBe(3)
        ->and($rows[1]->bandwidth_mb)->toBe(2);

    $plan = Plan::factory()->create(['max_bandwidth_mb' => 10]);
    $this->owner->forceFill(['plan_id' => $plan->id])->save();

    expect(app(AccountLimits::class)->limit($this->owner->fresh(), 'bandwidth_mb'))->toBe(10)
        ->and(app(AccountLimits::class)->used($this->owner->fresh(), 'bandwidth_mb'))->toBe(3);
});

it('counts the files of an account as inodes', function () {
    app(WebsiteFileService::class)->write($this->site, 'index.html', '<h1>Hello</h1>');

    expect(app(AccountLimits::class)->used($this->owner, 'inodes'))->toBeGreaterThan(0);
});

it('shows traffic and inodes on the dashboard', function () {
    UsageSnapshot::query()->create([
        'user_id' => $this->owner->id,
        'website_id' => $this->site->id,
        'captured_on' => now()->toDateString(),
        'visits' => 4,
        'bandwidth_mb' => 7,
        'cumulative_mb' => 7,
        'disk_mb' => 0,
    ]);

    $this->actingAs($this->owner)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('usage.bandwidth.used', 7)
            ->where('usage.bandwidth.limit', 10240)
            ->has('usage.inodes.used'));
});

it('mails a welcome note when an account is made', function () {
    $transport = app('mailer')->getSymfonyTransport();
    $before = count($transport->messages());

    app(AccountService::class)->create($this->admin, [
        'email' => 'welcome@example.com',
        'password' => 'secret-pass-1',
    ]);

    $messages = $transport->messages();

    expect(count($messages))->toBe($before + 1)
        ->and($messages[count($messages) - 1]->getOriginalMessage()->getSubject())
        ->toContain('ready');
});

it('mails a password link that opens the set-password page', function () {
    User::factory()->create(['email' => 'forgot@example.com']);

    $transport = app('mailer')->getSymfonyTransport();
    $before = count($transport->messages());

    $this->post('/forgot-password', ['email' => 'forgot@example.com'])
        ->assertRedirect(route('login'))
        ->assertSessionHas('success');

    $messages = $transport->messages();
    expect(count($messages))->toBe($before + 1);

    $body = (string) $messages[count($messages) - 1]->getOriginalMessage()->getTextBody();
    preg_match('#https?://\S+#', $body, $matches);

    expect($matches[0] ?? '')->not->toBe('');

    $this->get($matches[0])->assertOk();
});

it('gives the same answer for an unknown address', function () {
    $this->post('/forgot-password', ['email' => 'nobody@example.com'])
        ->assertRedirect(route('login'))
        ->assertSessionHas('success');
});

it('places an account on a server and routes its tasks there', function () {
    $this->actingAs($this->admin)
        ->post('/admin/servers', [
            'name' => 'Frankfurt',
            'hostname' => 'srv-fra.test',
            'ip' => '203.0.113.10',
            'max_accounts' => '5',
            'notes' => 'EU',
            'is_default' => true,
        ])
        ->assertRedirect();

    $server = Server::query()->where('hostname', 'srv-fra.test')->sole();

    expect($server->is_default)->toBeTrue();

    $account = app(AccountService::class)->create($this->admin, [
        'email' => 'placed@example.com',
        'password' => 'secret-pass-1',
        'server_id' => $server->id,
    ]);

    expect($account->server_id)->toBe($server->id);

    $website = Website::factory()->create([
        'user_id' => $account->id,
        'domain' => 'placed-'.$this->domain,
    ]);

    $task = app(HostTaskService::class)->queue($account, 'dns', 'Test', 'true', $website);

    expect($task->server_id)->toBe($server->id)
        ->and(app(HostTaskService::class)->pending($server->id)->pluck('id')->all())->toBe([$task->id]);
});

it('refuses an account when the server is full', function () {
    $server = Server::factory()->create(['max_accounts' => 1]);
    User::factory()->create(['server_id' => $server->id]);

    $this->expectException(ValidationException::class);

    app(AccountService::class)->create($this->admin, [
        'email' => 'full@example.com',
        'password' => 'secret-pass-1',
        'server_id' => $server->id,
    ]);
});

it('saves traffic and inode limits on a plan', function () {
    $this->actingAs($this->admin)
        ->post('/admin/plans', [
            'name' => 'Traffic plan',
            'limits' => [
                'websites' => '5',
                'databases' => '5',
                'mailboxes' => '5',
                'ftp_accounts' => '2',
                'disk_mb' => '1024',
                'bandwidth_mb' => '2048',
                'inodes' => '5000',
            ],
        ])
        ->assertRedirect();

    $plan = Plan::query()->where('name', 'Traffic plan')->sole();

    expect($plan->max_bandwidth_mb)->toBe(2048)
        ->and($plan->max_inodes)->toBe(5000);
});

it('installs an app that needs no database', function () {
    $this->actingAs($this->owner)
        ->post('/websites/'.$this->site->id.'/apps', ['app' => 'phpmyadmin'])
        ->assertRedirect();

    $install = AppInstall::query()->sole();

    expect($install->database_id)->toBeNull()
        ->and($install->admin_url)->toBe('https://'.$this->domain.'/');
});

it('reports the worker state', function () {
    $worker = app(HostWorker::class);

    expect($worker->cronLine())->toContain('artisan schedule:run');

    $this->artisan('panel:host-worker', ['--status' => true])->assertSuccessful();
});

it('opens the server page for an administrator only', function () {
    $this->actingAs($this->admin)
        ->get('/admin/servers')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/Servers')->has('servers'));

    $this->actingAs($this->owner)->get('/admin/servers')->assertForbidden();
});
