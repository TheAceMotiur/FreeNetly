<?php

namespace App\Services;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * The package catalog and read-only package information.
 *
 * The catalog file is the same one the helper checks, so the panel can only
 * ask for packages that are on the list.
 */
class PackageCatalog
{
    /**
     * @return array<string, string> name => description
     */
    public function all(): array
    {
        $path = (string) config('panel.package_catalog');

        if (! is_file($path)) {
            return [];
        }

        $packages = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $parts = explode('|', $line, 2);
            $name = trim($parts[0]);

            if ($name === '') {
                continue;
            }

            $packages[$name] = trim($parts[1] ?? '');
        }

        return $packages;
    }

    public function isAllowed(string $name): bool
    {
        return array_key_exists($name, $this->all());
    }

    /**
     * @return list<array{name: string, version: string}>
     */
    public function installed(?string $search = null, int $limit = 200): array
    {
        $output = $this->output('dpkg-query', ['-W', '-f=${Package}\t${Version}\t${Status}\n']);

        if ($output === null) {
            return [];
        }

        $packages = [];
        $needle = $search !== null ? mb_strtolower($search) : null;

        foreach (explode("\n", $output) as $line) {
            $parts = explode("\t", $line);

            if (count($parts) < 3 || $parts[2] !== 'install ok installed') {
                continue;
            }

            $name = $parts[0];

            if ($needle !== null && $needle !== '' && ! str_contains(mb_strtolower($name), $needle)) {
                continue;
            }

            $packages[] = ['name' => $name, 'version' => $parts[1]];

            if (count($packages) >= $limit) {
                break;
            }
        }

        return $packages;
    }

    /**
     * @return list<string>
     */
    public function installedNames(): array
    {
        return array_column($this->installed(null, 5000), 'name');
    }

    /**
     * @return list<array{name: string, version: string, origin: string}>
     */
    public function updates(): array
    {
        $output = $this->output('apt', ['list', '--upgradable']);

        if ($output === null) {
            return [];
        }

        $updates = [];

        foreach (explode("\n", $output) as $line) {
            if (! str_contains($line, '/') || str_starts_with($line, 'Listing')) {
                continue;
            }

            $parts = preg_split('/\s+/', trim($line)) ?: [];
            $nameAndOrigin = explode('/', $parts[0]);
            $updates[] = [
                'name' => $nameAndOrigin[0],
                'origin' => $nameAndOrigin[1] ?? '',
                'version' => $parts[1] ?? '',
            ];
        }

        return $updates;
    }

    /**
     * @return list<string>
     */
    public function timezones(): array
    {
        $output = $this->output('timedatectl', ['list-timezones']);

        return $output === null ? [] : array_values(array_filter(explode("\n", $output)));
    }

    private function output(string $command, array $arguments = []): ?string
    {
        try {
            $process = new Process([$command, ...$arguments], timeout: 30);
            $process->run();

            if (! $process->isSuccessful()) {
                return null;
            }

            return trim($process->getOutput());
        } catch (Throwable) {
            return null;
        }
    }
}
