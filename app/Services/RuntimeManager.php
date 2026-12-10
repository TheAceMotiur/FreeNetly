<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * Runs a site on PHP, Node.js or Python. PHP gets an FPM pool. Node and Python
 * get a systemd unit and an Nginx proxy. The panel writes the files, then one
 * host task copies them and reloads the services.
 */
class RuntimeManager
{
    private const RUNTIMES = ['php', 'node', 'python'];

    private const PHP_EXTENSIONS = [
        'bcmath', 'curl', 'gd', 'imagick', 'intl', 'mbstring', 'opcache',
        'pdo_mysql', 'redis', 'soap', 'xml', 'zip',
    ];

    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly WebsiteFileService $files,
        private readonly ResourcePolicy $policy,
    ) {}

    /**
     * @return array<string, array<int, array{value: string, label: string}>>
     */
    public function available(): array
    {
        return [
            'php' => array_map(fn (string $version): array => [
                'value' => $version,
                'label' => 'PHP '.$version,
            ], config('panel.php_versions', [])),
            'node' => [
                ['value' => '22', 'label' => 'Node.js 22 LTS'],
                ['value' => '20', 'label' => 'Node.js 20 LTS'],
            ],
            'python' => [
                ['value' => '3.12', 'label' => 'Python 3.12'],
                ['value' => '3.11', 'label' => 'Python 3.11'],
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function phpExtensions(): array
    {
        return self::PHP_EXTENSIONS;
    }

    /**
     * @param  array<int, string>  $extensions
     */
    public function applyPhp(Website $website, User $actor, string $version, array $extensions): HostTask
    {
        if (! in_array($version, (array) config('panel.php_versions'), true)) {
            throw ValidationException::withMessages(['runtime_version' => 'This PHP version is not installed on the host.']);
        }

        $extensions = array_values(array_intersect($extensions, self::PHP_EXTENSIONS));
        $path = $this->write($website, 'php-pool.conf', $this->poolConfig($website, $extensions));

        $website->update([
            'runtime' => 'php',
            'php_version' => $version,
            'php_extensions' => $extensions,
        ]);

        $commands = ['cp '.escapeshellarg($path).' '.escapeshellarg('/etc/php/'.$version.'/fpm/pool.d/'.$website->domain.'.conf')];

        foreach ($extensions as $extension) {
            $commands[] = 'phpenmod -v '.escapeshellarg($version).' '.escapeshellarg($extension);
        }

        $commands[] = 'php-fpm'.$version.' -t';
        $commands[] = 'systemctl reload php'.$version.'-fpm';

        return $this->tasks->queue($actor, 'runtime', 'PHP '.$version.' pool for '.$website->domain, $commands, $website);
    }

    /**
     * @param  array{runtime: string, version: string, port: int, root?: string|null, command?: string|null, env?: array<string, string>}  $data
     */
    public function applyApp(Website $website, User $actor, array $data): HostTask
    {
        $runtime = (string) ($data['runtime'] ?? '');

        if (! in_array($runtime, ['node', 'python'], true)) {
            throw ValidationException::withMessages(['runtime' => 'Choose Node.js or Python for an application.']);
        }

        $port = (int) ($data['port'] ?? 0);

        if ($port < 1024 || $port > 65535) {
            throw ValidationException::withMessages(['app_port' => 'Use a port between 1024 and 65535.']);
        }

        $taken = Website::query()
            ->where('app_port', $port)
            ->whereKeyNot($website->id)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['app_port' => 'Another site uses this port.']);
        }

        $env = collect($data['env'] ?? [])
            ->mapWithKeys(fn ($value, $key): array => [strtoupper((string) $key) => (string) $value])
            ->all();

        foreach (array_keys($env) as $key) {
            if (preg_match('/^[A-Z_][A-Z0-9_]*$/', (string) $key) !== 1) {
                throw ValidationException::withMessages(['env' => 'Use upper case names like APP_ENV for the environment.']);
            }
        }

        $root = trim((string) ($data['root'] ?? '')) ?: ltrim($website->domain, '/');
        $this->files->resolve($website, $root);
        $command = trim((string) ($data['command'] ?? '')) ?: ($runtime === 'node' ? 'npm start' : 'gunicorn app:app');

        $website->update([
            'runtime' => $runtime,
            'runtime_version' => (string) ($data['version'] ?? ''),
            'app_port' => $port,
            'app_root' => $root,
            'app_command' => $command,
            'env' => $env,
        ]);

        $unit = $this->write($website, 'app.service', $this->unitConfig($website, $runtime, $root, $command, $env));
        $proxy = $this->write($website, 'proxy.conf', $this->proxyConfig($website, $port));
        $unitName = 'freenetly-'.str_replace('.', '-', $website->domain);

        return $this->tasks->queue($actor, 'runtime', ucfirst($runtime).' app for '.$website->domain, [
            'cp '.escapeshellarg($unit).' '.escapeshellarg('/etc/systemd/system/'.$unitName.'.service'),
            'cp '.escapeshellarg($proxy).' '.escapeshellarg('/etc/nginx/snippets/'.$unitName.'.conf'),
            'systemctl daemon-reload',
            'systemctl enable --now '.$unitName,
            'nginx -t',
            'systemctl reload nginx',
        ], $website);
    }

    public function stop(Website $website, User $actor): HostTask
    {
        $unitName = 'freenetly-'.str_replace('.', '-', $website->domain);

        return $this->tasks->queue($actor, 'runtime', 'Stop application '.$website->domain, [
            'systemctl stop '.$unitName,
            'systemctl disable '.$unitName,
        ], $website);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Website $website): array
    {
        return [
            'runtime' => $website->runtime,
            'version' => $website->runtime_version,
            'port' => $website->app_port,
            'root' => $website->app_root,
            'command' => $website->app_command,
            'env' => $website->env ?? [],
            'phpVersion' => $website->php_version,
            'phpExtensions' => $website->php_extensions ?? [],
            'available' => $this->available(),
            'phpExtensionsAvailable' => self::PHP_EXTENSIONS,
            'unitPath' => $this->path($website, 'app.service'),
            'proxyPath' => $this->path($website, 'proxy.conf'),
        ];
    }

    private function poolConfig(Website $website, array $extensions): string
    {
        $sock = '/run/php/freenetly-'.str_replace('.', '-', $website->domain).'.sock';
        $user = $website->user?->username ?: 'www-data';
        $memory = (string) (($website->php_settings['memory_limit'] ?? null) ?: '256M');

        return implode("\n", [
            '; Written by FreeNetly. Do not edit by hand.',
            '[freenetly-'.$website->domain.']',
            'user = '.$user,
            'group = '.$user,
            'listen = '.$sock,
            'listen.owner = www-data',
            'listen.group = www-data',
            'pm = ondemand',
            'pm.max_children = '.$this->policy->maxChildren($website),
            'pm.max_requests = 500',
            'pm.process_idle_timeout = 10s',
            'php_admin_value[memory_limit] = '.$memory,
            'php_admin_value[upload_max_filesize] = 64M',
            'php_admin_value[post_max_size] = 64M',
            '; Extensions: '.implode(' ', $extensions),
            '',
        ]);
    }

    /**
     * @param  array<string, string>  $env
     */
    private function unitConfig(Website $website, string $runtime, string $root, string $command, array $env): string
    {
        $user = $website->user?->username ?: 'www-data';
        $working = rtrim($this->files->root($website), '/').'/'.trim($root, '/');
        $binary = $runtime === 'node' ? '/usr/bin/node' : '/usr/bin/python3';
        $envLines = collect($env)->map(fn (string $value, string $key): string => 'Environment='.$key.'='.$value)->implode("\n");
        $limitLines = $website->user instanceof User
            ? implode("\n", $this->policy->unitLines($website->user))
            : '';

        return implode("\n", array_filter([
            '[Unit]',
            'Description=FreeNetly app '.$website->domain,
            'After=network.target',
            '',
            '[Service]',
            'Type=simple',
            'User='.$user,
            'WorkingDirectory='.$working,
            'ExecStart=/bin/bash -lc '.escapeshellarg($command),
            $envLines !== '' ? $envLines : null,
            $limitLines !== '' ? $limitLines : null,
            'Restart=always',
            'RestartSec=5',
            '',
            '[Install]',
            'WantedBy=multi-user.target',
            '',
        ]));
    }

    private function proxyConfig(Website $website, int $port): string
    {
        return implode("\n", [
            '# Written by FreeNetly for '.$website->domain,
            'location / {',
            '    proxy_pass http://127.0.0.1:'.$port.';',
            '    proxy_http_version 1.1;',
            '    proxy_set_header Host $host;',
            '    proxy_set_header X-Real-IP $remote_addr;',
            '    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;',
            '    proxy_set_header X-Forwarded-Proto $scheme;',
            '    proxy_set_header Upgrade $http_upgrade;',
            '    proxy_set_header Connection "upgrade";',
            '}',
            '',
        ]);
    }

    private function write(Website $website, string $name, string $contents): string
    {
        $directory = $this->path($website, '');
        File::ensureDirectoryExists($directory, 0750, true);
        $path = $directory.'/'.$name;
        file_put_contents($path, $contents);

        return $path;
    }

    private function path(Website $website, string $name): string
    {
        $directory = storage_path('app/private/runtime/'.$website->domain);

        return $name === '' ? $directory : $directory.'/'.$name;
    }
}
