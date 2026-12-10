<?php

use App\Models\User;
use App\Models\Website;
use App\Services\AccountHome;
use App\Services\StackManager;

beforeEach(function () {
    config(['panel.installer.apply_to_host' => false]);

    app(StackManager::class)->install();

    $this->admin = User::factory()->admin()->create();
});

it('creates a Linux home folder for a new account', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.users.store'), [
            'name' => 'Maya Chen',
            'email' => 'maya@example.com',
            'password' => 'Strong-pass1',
            'role' => 'user',
        ])
        ->assertRedirect(route('admin.users.index'));

    $user = User::query()->where('email', 'maya@example.com')->sole();

    expect($user->username)->toBe('maya')
        ->and($user->isHostingAccount())->toBeTrue()
        ->and($user->homePath())->toBe('/home/maya')
        ->and($user->home_directory)->toBeNull();
});

it('puts a new site of an account under its home folder', function () {
    $owner = User::factory()->create(['role' => 'user', 'username' => 'maya']);

    $this->actingAs($owner)
        ->post(route('websites.store'), [
            'domain' => 'maya.example.com',
            'document_root' => '',
            'php_version' => '8.4',
            'port' => 80,
            'status' => 'active',
        ])
        ->assertRedirect();

    $site = Website::query()->where('domain', 'maya.example.com')->sole();

    expect($site->document_root)->toBe('/home/maya/maya.example.com/public_html');
});

it('keeps the server folder for an administrator site', function () {
    $this->actingAs($this->admin)
        ->post(route('websites.store'), [
            'domain' => 'server.example.com',
            'document_root' => '',
            'php_version' => '8.4',
            'port' => 80,
            'status' => 'active',
        ])
        ->assertRedirect();

    $site = Website::query()->where('domain', 'server.example.com')->sole();

    expect($site->document_root)->toBe('/var/www/server.example.com/public_html');
});

it('does not make a Linux user for an administrator', function () {
    $result = app(AccountHome::class)->provision($this->admin);

    expect($result['status'])->toBe('skipped');
});
