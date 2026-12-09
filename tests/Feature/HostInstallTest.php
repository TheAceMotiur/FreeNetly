<?php

use App\Models\StackInstall;
use App\Models\Website;
use App\Services\ConfigPublisher;
use App\Services\PreflightInspector;
use App\Services\ServiceProbe;
use App\Services\StackManager;
use App\Services\WebServerConfigGenerator;
use Inertia\Testing\AssertableInertia as Assert;

it('records progress and every host step in the receipt', function () {
    Website::factory()->create(['engine' => 'apache', 'php_version' => '8.2']);

    app(StackManager::class)->install();

    $install = StackInstall::query()->sole();

    expect($install->progress)->toBe(100)
        ->and($install->stage)->toBe('Finished')
        ->and($install->host_applied)->toBeFalse()
        ->and($install->finished_at)->not->toBeNull()
        ->and(collect($install->steps)->pluck('key')->all())
        ->toContain('packages', 'certificates', 'publish', 'test', 'reload', 'verify');
});

it('queues the host commands instead of pretending they ran', function () {
    app(StackManager::class)->install();

    $steps = collect(StackInstall::query()->sole()->steps);
    $packages = $steps->firstWhere('key', 'packages');
    $publish = $steps->firstWhere('key', 'publish');

    expect($packages['status'])->toBe('pending')
        ->and($packages['detail'])->toContain('queued')
        ->and($publish['status'])->toBe('pending')
        ->and($publish['detail'])->toContain('needs root');
});

it('asks for room for the queued packages', function () {
    $report = app(PreflightInspector::class)->inspect(['nginx', 'apache', 'database', 'php', 'ftp', 'phpmyadmin', 'mail', 'dns']);
    $disk = collect($report['checks'])->firstWhere('key', 'disk');

    expect($disk['detail'])->toContain('queued package')
        ->and($disk['detail'])->toContain('MB base');
});

it('prepares host files with a loopback listener and one pair per site', function () {
    app(StackManager::class)->install();
    Website::factory()->create(['domain' => 'example.com', 'ssl_enabled' => true]);

    $files = app(ConfigPublisher::class)->hostFiles();

    expect($files)->toHaveKey('/etc/nginx/sites-available/example.com.conf')
        ->and($files)->toHaveKey('/etc/apache2/sites-available/example.com.conf')
        ->and($files['/etc/apache2/conf-available/freenetly-ports.conf'])->toContain('Listen 127.0.0.1:8080')
        ->and($files['/etc/nginx/sites-available/example.com.conf'])->toContain('proxy_pass http://127.0.0.1:8080;')
        ->and($files['/etc/apache2/sites-available/example.com.conf'])->toContain('<VirtualHost 127.0.0.1:8080>');
});

it('follows the configured backend port in every generated file', function () {
    config(['panel.stack.components.apache.port' => 9080]);

    $website = Website::factory()->create(['engine' => 'hybrid']);
    $generator = app(WebServerConfigGenerator::class);

    expect($generator->hybridFront($website))->toContain('proxy_pass http://127.0.0.1:9080;')
        ->and($generator->hybridBackend($website))->toContain('<VirtualHost 127.0.0.1:9080>');
});

it('sees phpMyAdmin through its files, not a binary', function () {
    $path = (string) tempnam(sys_get_temp_dir(), 'pma');
    $probe = app(ServiceProbe::class);

    expect($probe->detect(['binaries' => [], 'paths' => [$path]]))->toBe($path);

    @unlink($path);
});

it('does not start a second install while one is running', function () {
    $running = StackInstall::query()->create([
        'stack' => 'hybrid',
        'method' => 'fast',
        'mode' => 'install',
        'status' => StackInstall::STATUS_RUNNING,
        'progress' => 12,
        'stage' => 'Installing packages',
        'components' => [],
        'php_versions' => ['8.4'],
        'steps' => [],
    ]);

    $this->post(route('installer.store'))->assertRedirect(route('installer.index'));

    expect(StackInstall::query()->count())->toBe(1)
        ->and($running->fresh()->status)->toBe(StackInstall::STATUS_RUNNING);
});

it('sends the progress, the stage and the step output to the page', function () {
    app(StackManager::class)->install();

    $this->get(route('installer.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('current.hostActions', false)
            ->where('lastInstall.progress', 100)
            ->where('lastInstall.running', false)
            ->where('lastInstall.hostApplied', false)
            ->where('lastInstall.steps.0.key', 'preflight'));
});
