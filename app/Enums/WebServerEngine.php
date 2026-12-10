<?php

namespace App\Enums;

enum WebServerEngine: string
{
    case Hybrid = 'hybrid';
    case Apache = 'apache';
    case Nginx = 'nginx';
    case OpenLiteSpeed = 'openlitespeed';
    case Lighttpd = 'lighttpd';

    public function label(): string
    {
        return match ($this) {
            self::Hybrid, self::Apache => 'Apache',
            self::Nginx => 'Nginx',
            self::OpenLiteSpeed => 'OpenLiteSpeed',
            self::Lighttpd => 'Lighttpd',
        };
    }

    public function tagline(): string
    {
        return match ($this) {
            self::Hybrid, self::Apache => 'Battle-tested with .htaccess support and a huge module ecosystem',
            self::Nginx => 'High concurrency, low memory usage and a first-class reverse proxy',
            self::OpenLiteSpeed => 'LSAPI workers with built-in page caching for fast PHP throughput',
            self::Lighttpd => 'Tiny memory footprint with native FastCGI and clean config syntax',
        };
    }

    public function configDirectory(): string
    {
        return match ($this) {
            self::Nginx => '/etc/nginx/sites-available',
            self::Hybrid, self::Apache => '/etc/apache2/sites-available',
            self::OpenLiteSpeed => '/usr/local/lsws/conf/vhosts',
            self::Lighttpd => '/etc/lighttpd/conf-available',
        };
    }

    public function backendConfigDirectory(): string
    {
        return '/etc/apache2/sites-available';
    }

    public function configExtension(): string
    {
        return 'conf';
    }

    public function restartCommand(): string
    {
        return match ($this) {
            self::Hybrid, self::Apache => 'sudo systemctl reload apache2',
            self::Nginx => 'sudo systemctl reload nginx',
            self::OpenLiteSpeed => 'sudo /usr/local/lsws/bin/lswsctrl restart',
            self::Lighttpd => 'sudo systemctl reload lighttpd',
        };
    }

    public function supportsHttp2(): bool
    {
        return $this !== self::Lighttpd;
    }

    public function phpHandler(): string
    {
        return match ($this) {
            self::Hybrid, self::Apache => 'PHP-FPM over a Unix socket with mod_proxy_fcgi',
            self::Nginx => 'PHP-FPM over a Unix socket with fastcgi_pass',
            self::OpenLiteSpeed => 'lsphp via the LSAPI SAPI',
            self::Lighttpd => 'PHP-FPM over a Unix socket with fastcgi.server',
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function options(): array
    {
        return array_map(static fn (self $engine): array => [
            'value' => $engine->value,
            'label' => $engine->label(),
            'tagline' => $engine->tagline(),
            'port' => 80,
            'configDirectory' => $engine->configDirectory(),
            'configExtension' => $engine->configExtension(),
            'restartCommand' => $engine->restartCommand(),
            'supportsHttp2' => $engine->supportsHttp2(),
            'phpHandler' => $engine->phpHandler(),
        ], self::cases());
    }
}
