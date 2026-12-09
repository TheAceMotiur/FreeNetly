<?php

namespace App\Services;

use Symfony\Component\Process\Process;
use Throwable;

final class ServiceProbe
{
    /**
     * @var array<string, string|null>
     */
    private array $versions = [];

    /**
     * @return array<int, array{key: string, label: string, category: string, binaries: array<int, string>, path: string|null, installed: bool}>
     */
    public function all(): array
    {
        /** @var array<int, array{key: string, label: string, category: string, binaries: array<int, string>}> $services */
        $services = config('panel.services', []);

        return array_map(function (array $service): array {
            $path = $this->path($service['binaries']);

            return [
                'key' => $service['key'],
                'label' => $service['label'],
                'category' => $service['category'],
                'binaries' => $service['binaries'],
                'path' => $path,
                'installed' => $path !== null,
            ];
        }, $services);
    }

    /**
     * @return array{installed: int, total: int, categories: array<int, array{name: string, services: array<int, array<string, mixed>>}>}
     */
    public function summary(): array
    {
        $services = $this->all();
        $categories = [];

        foreach ($services as $service) {
            $categories[$service['category']][] = $service;
        }

        return [
            'installed' => count(array_filter($services, static fn (array $service): bool => $service['installed'])),
            'total' => count($services),
            'categories' => array_map(
                static fn (string $name, array $items): array => ['name' => $name, 'services' => $items],
                array_keys($categories),
                array_values($categories),
            ),
        ];
    }

    /**
     * Locate an executable without invoking a shell.
     *
     * @param  array<int, string>  $binaries
     */
    public function path(array $binaries): ?string
    {
        $directories = array_filter(
            explode(PATH_SEPARATOR, (string) getenv('PATH')),
            static fn (string $directory): bool => trim($directory) !== '',
        );

        $extensions = PHP_OS_FAMILY === 'Windows' ? ['.exe', '.bat', '.cmd', ''] : [''];

        foreach ($binaries as $binary) {
            foreach ($extensions as $extension) {
                foreach ($directories as $directory) {
                    $candidate = rtrim(trim($directory), '/\\').DIRECTORY_SEPARATOR.$binary.$extension;

                    if (is_file($candidate) && is_executable($candidate)) {
                        return $candidate;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Ask the installed binary for its version, with a short bounded timeout.
     *
     * @param  array<int, string>  $binaries
     */
    public function version(array $binaries): ?string
    {
        $key = implode('|', $binaries);

        if (array_key_exists($key, $this->versions)) {
            return $this->versions[$key];
        }

        $path = $this->path($binaries);

        if ($path === null) {
            return $this->versions[$key] = null;
        }

        foreach ([['--version'], ['-v'], ['version']] as $arguments) {
            try {
                $process = new Process([$path, ...$arguments], base_path(), null, null, 2.0);
                $process->run();
                $output = trim($process->getOutput().' '.$process->getErrorOutput());

                if ($output !== '' && preg_match('/\d+\.\d+(?:\.\d+)?/', $output, $matches) === 1) {
                    return $this->versions[$key] = $matches[0];
                }
            } catch (Throwable) {
                continue;
            }
        }

        return $this->versions[$key] = null;
    }

    /**
     * Find a component on the host: an executable first, then a known file.
     * phpMyAdmin ships no binary, so a file check is the only honest test.
     *
     * @param  array<string, mixed>  $definition
     */
    public function detect(array $definition): ?string
    {
        /** @var array<int, string> $binaries */
        $binaries = $definition['binaries'] ?? [];
        $path = $binaries === [] ? null : $this->path($binaries);

        if ($path !== null) {
            return $path;
        }

        /** @var array<int, string> $paths */
        $paths = $definition['paths'] ?? [];

        return $this->exists($paths);
    }

    /**
     * @param  array<int, string>  $paths
     */
    public function exists(array $paths): ?string
    {
        foreach ($paths as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Drop the cached versions so a fresh install is detected again.
     */
    public function flush(): void
    {
        $this->versions = [];
    }

    public function portOpen(int $port, float $timeout = 0.3): bool
    {
        $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, $timeout);

        if (is_resource($connection)) {
            fclose($connection);

            return true;
        }

        return false;
    }

    /**
     * @return array{name: string, install: string, user: string}|null
     */
    public function packageManager(): ?array
    {
        $managers = [
            ['name' => 'apt', 'binaries' => ['apt-get'], 'install' => 'apt-get install -y', 'user' => 'root'],
            ['name' => 'dnf', 'binaries' => ['dnf'], 'install' => 'dnf install -y', 'user' => 'root'],
            ['name' => 'apk', 'binaries' => ['apk'], 'install' => 'apk add --no-cache', 'user' => 'root'],
            ['name' => 'brew', 'binaries' => ['brew'], 'install' => 'brew install', 'user' => 'the current user'],
            ['name' => 'winget', 'binaries' => ['winget'], 'install' => 'winget install', 'user' => 'the current user'],
        ];

        foreach ($managers as $manager) {
            if ($this->path($manager['binaries']) !== null) {
                return ['name' => $manager['name'], 'install' => $manager['install'], 'user' => $manager['user']];
            }
        }

        return null;
    }

    public function isElevated(): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return false;
        }

        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }
}
