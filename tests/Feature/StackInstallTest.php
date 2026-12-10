<?php

use App\Enums\HostingStack;
use App\Models\ServerStack;
use App\Models\StackInstall;
use App\Models\User;
use App\Models\Website;
use App\Services\InstallerAccess;
use App\Services\StackManager;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());
});

it('installs the Apache stack in one click and realigns every site', function () {
    $site = Website::factory()->create([
        'engine' => 'lighttpd',
        'php_version' => '8.2',
    ]);

    $this->post(route('installer.store'))
        ->assertRedirect(route('installer.index'));

    $site->refresh();
    $install = StackInstall::query()->sole();

    expect(app(StackManager::class)->stack())->toBe(HostingStack::Hybrid)
        ->and($site->engine->value)->toBe('apache')
        ->and($site->php_version)->toBe('8.4')
        ->and($install->status)->toBe(StackInstall::STATUS_SUCCEEDED)
        ->and($install->converted)->toBe(1);
});

it('shows the one Apache stack with every bundled component', function () {
    $this->get(route('installer.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('installer/Index')
            ->where('stack.value', 'hybrid')
            ->where('stack.label', 'Apache')
            ->has('stack.components', 7)
            ->where('stack.components.0.key', 'apache')
            ->where('stack.components.0.port', 80)
            ->where('current.installed', false));
});

it('only offers Apache, MySQL and the installed PHP runtime', function () {
    app(StackManager::class)->install();

    $this->get(route('websites.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('phpVersions', ['8.4'])
            ->where('stack.label', 'Apache')
            ->where('stack.databaseEngine', 'mysql'));

    $this->get(route('services'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('engines', 1)
            ->where('engines.0.value', 'apache'));

    expect(app(StackManager::class)->available())->each->toBeTrue();
});

it('reaches mail and FTP because the Apache stack bundles them', function () {
    app(StackManager::class)->install();

    $this->get(route('mail.index'))->assertOk();
    $this->get(route('ftp.index'))->assertOk();
});

it('moves a single legacy website onto Apache', function () {
    app(StackManager::class)->install();

    $site = Website::factory()->create([
        'engine' => 'lighttpd',
        'php_version' => '8.2',
    ]);

    $this->post(route('websites.convert', $site))
        ->assertRedirect(route('websites.index'));

    expect($site->fresh()->engine->value)->toBe('apache')
        ->and($site->fresh()->php_version)->toBe('8.4');
});

it('reinstalls over an installed stack and records the reinstall mode', function () {
    app(StackManager::class)->install();
    $site = Website::factory()->create(['engine' => 'apache', 'php_version' => '8.4']);

    $this->post(route('installer.store'))
        ->assertRedirect(route('installer.index'));

    $install = StackInstall::query()->latest('id')->first();

    expect($install->mode)->toBe('reinstall')
        ->and($install->converted)->toBe(0)
        ->and($site->fresh()->engine->value)->toBe('apache')
        ->and(app(StackManager::class)->componentVersion('apache'))->toBe('Apache 2.4.62');
});

it('rolls back to the stack and mappings that existed before the install', function () {
    $site = Website::factory()->create(['engine' => 'lighttpd', 'php_version' => '8.2']);

    $this->post(route('installer.store'));
    $install = StackInstall::query()->latest('id')->first();

    expect($site->fresh()->engine->value)->toBe('apache');

    $this->post(route('installer.rollback', $install))
        ->assertRedirect(route('installer.index'));

    expect($site->fresh()->engine->value)->toBe('lighttpd')
        ->and($site->fresh()->php_version)->toBe('8.2')
        ->and(ServerStack::query()->count())->toBe(0);
});

it('uninstalls the stack and locks the panel again', function () {
    app(StackManager::class)->install();

    $this->delete(route('installer.destroy'))
        ->assertRedirect(route('installer.index'));

    expect(ServerStack::query()->count())->toBe(0);

    $this->get(route('dashboard'))->assertRedirect(route('installer.index'));
});

it('locks the installer for remote clients without the token', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->get(route('installer.index'))
        ->assertForbidden();

    $token = app(InstallerAccess::class)->token();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->get(route('installer.index', ['token' => $token]))
        ->assertOk();
});
