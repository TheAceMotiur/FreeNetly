<?php

namespace App\Enums;

enum HostingStack: string
{
    case Hybrid = 'hybrid';

    public function label(): string
    {
        return 'Apache';
    }

    public function tagline(): string
    {
        return 'Apache serves every site on ports 80 and 443';
    }

    public function description(): string
    {
        return 'Apache answers on ports 80 and 443 for every site, so .htaccess, mod_rewrite and legacy code work without changes. PHP runs through PHP-FPM over a Unix socket. One web server keeps the setup easy to read and to debug.';
    }

    public function webServer(): WebServerEngine
    {
        return WebServerEngine::Apache;
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public function features(): array
    {
        return [
            ['label' => 'Web server', 'value' => 'Apache on ports 80 and 443'],
            ['label' => 'PHP handler', 'value' => 'PHP-FPM over a Unix socket with mod_proxy_fcgi'],
            ['label' => 'Per-directory overrides', 'value' => '.htaccess honoured by Apache (AllowOverride All)'],
            ['label' => 'URL rewriting', 'value' => 'mod_rewrite in Apache'],
            ['label' => 'HTTP/2', 'value' => 'Enabled on TLS virtual hosts'],
            ['label' => 'Reload command', 'value' => WebServerEngine::Apache->restartCommand()],
        ];
    }

    /**
     * The PHP minor version this panel provisions, taken from the runtime so
     * the recorded stack always matches the host it runs on.
     */
    public static function phpVersion(): string
    {
        $version = explode('.', PHP_VERSION);

        return $version[0].'.'.$version[1];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function componentCatalogue(): array
    {
        /** @var array<string, array<string, mixed>> $catalogue */
        $catalogue = config('panel.stack.components', []);
        $php = self::phpVersion();

        $catalogue['php']['version'] = 'PHP '.$php;
        $catalogue['php']['package'] = 'php'.$php.'-fpm';

        return $catalogue;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function options(): array
    {
        $stack = self::Hybrid;
        $components = [];

        foreach ($stack->componentCatalogue() as $key => $definition) {
            $components[] = [
                'key' => $key,
                'label' => $definition['label'],
                'icon' => $definition['icon'],
                'version' => $definition['version'],
                'package' => $definition['package'],
                'binaries' => $definition['binaries'] ?? [],
                'port' => $definition['port'] ?? null,
            ];
        }

        return [[
            'value' => $stack->value,
            'label' => $stack->label(),
            'tagline' => $stack->tagline(),
            'description' => $stack->description(),
            'engine' => $stack->webServer()->value,
            'engineLabel' => $stack->webServer()->label(),
            'components' => $components,
            'features' => $stack->features(),
        ]];
    }
}
