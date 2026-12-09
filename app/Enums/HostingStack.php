<?php

namespace App\Enums;

enum HostingStack: string
{
    case Hybrid = 'hybrid';

    public function label(): string
    {
        return 'Apache + Nginx';
    }

    public function tagline(): string
    {
        return 'Nginx in front, Apache behind it';
    }

    public function description(): string
    {
        return 'Nginx terminates TLS, compresses and serves static files on port 80/443, then proxies every request to Apache on 127.0.0.1:8080. Apache keeps .htaccess and mod_rewrite working, so existing WordPress and legacy sites need no changes.';
    }

    public function webServer(): WebServerEngine
    {
        return WebServerEngine::Hybrid;
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public function features(): array
    {
        return [
            ['label' => 'Front server', 'value' => 'Nginx on ports 80 and 443'],
            ['label' => 'Backend server', 'value' => 'Apache on 127.0.0.1:8080'],
            ['label' => 'PHP handler', 'value' => 'PHP-FPM through Apache mod_proxy_fcgi'],
            ['label' => 'Per-directory overrides', 'value' => '.htaccess honoured by Apache (AllowOverride All)'],
            ['label' => 'URL rewriting', 'value' => 'mod_rewrite in Apache, try_files in Nginx'],
            ['label' => 'HTTP/2', 'value' => 'Enabled on TLS server blocks'],
            ['label' => 'Reload command', 'value' => WebServerEngine::Hybrid->restartCommand()],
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
