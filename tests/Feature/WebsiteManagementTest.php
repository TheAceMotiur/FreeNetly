<?php

use App\Enums\WebServerEngine;
use App\Models\User;
use App\Models\Website;
use App\Services\StackManager;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(StackManager::class)->install();
    $this->actingAs(User::factory()->admin()->create());
});

function websitePayload(array $overrides = []): array
{
    return array_merge([
        'domain' => 'example.com',
        'engine' => 'nginx',
        'document_root' => '/var/www/example.com/public_html',
        'php_version' => '8.4',
        'port' => 80,
        'ssl_enabled' => true,
        'force_https' => true,
        'gzip_enabled' => true,
        'status' => 'active',
        'owner' => 'Maya Chen',
        'notes' => 'Primary marketing site.',
    ], $overrides);
}

it('creates every website on Apache whatever engine was submitted', function () {
    $this->post(route('websites.store'), websitePayload())
        ->assertRedirect();

    $website = Website::query()->sole();

    expect($website->domain)->toBe('example.com')
        ->and($website->engine)->toBe(WebServerEngine::Apache)
        ->and($website->ssl_enabled)->toBeTrue();
});

it('renders the Apache virtual host', function () {
    $website = Website::factory()->create([
        'domain' => 'shop.example.com',
        'engine' => WebServerEngine::Apache,
        'php_version' => '8.4',
    ]);

    $this->get(route('websites.show', $website))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('websites/Show')
            ->where('website.domain', 'shop.example.com')
            ->where('engine', 'apache')
            ->where('configPath', '/etc/apache2/sites-available/shop.example.com.conf')
            ->where('config', fn (string $config): bool => str_contains($config, '<VirtualHost *:80>')
                && str_contains($config, '<VirtualHost *:443>')
                && str_contains($config, 'SetHandler "proxy:unix:/run/php/php8.4-fpm.sock|fcgi://localhost"')
                && str_contains($config, 'ServerName shop.example.com')
                && str_contains($config, 'IncludeOptional /etc/apache2/freenetly/shop.example.com/*.conf')
                && str_contains($config, 'RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]')));
});

it('normalises the domain before storing it', function () {
    $this->post(route('websites.store'), websitePayload([
        'domain' => 'HTTPS://Example.COM/some/path',
    ]))->assertRedirect();

    expect(Website::query()->sole()->domain)->toBe('example.com');
});

it('rejects a duplicate domain', function () {
    Website::factory()->create(['domain' => 'example.com']);

    $this->post(route('websites.store'), websitePayload())
        ->assertSessionHasErrors('domain');
});

it('suspends a legacy site by pointing its engine at the maintenance root', function () {
    $website = Website::factory()->create([
        'engine' => WebServerEngine::Lighttpd,
        'status' => 'suspended',
    ]);

    $this->get(route('websites.show', $website))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('config', fn (string $config): bool => str_contains(
                $config,
                'server.document-root = "/var/www/suspended"',
            )));
});

it('deletes a website', function () {
    $website = Website::factory()->create();

    $this->delete(route('websites.destroy', $website))
        ->assertRedirect(route('websites.index'));

    expect(Website::query()->count())->toBe(0);
});
