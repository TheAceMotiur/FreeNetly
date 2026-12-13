<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Read-only information about the server. Nothing here needs root.
 */
class SystemInfo
{
    /**
     * The page reads the server once a minute. The calls to uname, timedatectl
     * and the version commands start a process each, so a cache keeps the
     * dashboard fast.
     *
     * @return array<string, string|int|float>
     */
    public function overview(): array
    {
        return Cache::remember('panel.system.overview', 60, fn (): array => $this->readOverview());
    }

    /**
     * Forget the stored copy, for example after a service restart.
     */
    public static function forget(): void
    {
        Cache::forget('panel.system.overview');
        Cache::forget('panel.system.services');
    }

    /**
     * @return array<string, string|int|float>
     */
    private function readOverview(): array
    {
        [$memoryTotal, $memoryFree] = $this->memory();
        $diskTotal = (float) (@disk_total_space('/') ?: 0);
        $diskFree = (float) (@disk_free_space('/') ?: 0);

        return [
            'hostname' => gethostname() ?: 'unknown',
            'os' => $this->osName(),
            'kernel' => $this->output('uname', ['-r']) ?? 'unknown',
            'uptime' => $this->uptime(),
            'load' => $this->load(),
            'timezone' => $this->output('timedatectl', ['show', '--property=Timezone', '--value']) ?? 'unknown',
            'memory_total' => $memoryTotal,
            'memory_used' => max(0, $memoryTotal - $memoryFree),
            'disk_total' => $diskTotal,
            'disk_free' => $diskFree,
            'php' => PHP_VERSION,
            'apache' => $this->version('apache2', ['-v'], '/Apache\/([0-9][0-9.]*)/'),
            'mariadb' => $this->version('mariadb', ['--version'], '/Distrib ([0-9][0-9.]*)/'),
        ];
    }

    /**
     * @return list<array{name: string, active: bool, state: string}>
     */
    public function services(): array
    {
        return Cache::remember('panel.system.services', 60, fn (): array => $this->readServices());
    }

    /**
     * @return list<array{name: string, active: bool, state: string}>
     */
    private function readServices(): array
    {
        $services = [];

        foreach ((array) config('panel.services') as $name) {
            $state = $this->output('systemctl', ['is-active', $name]);

            $services[] = [
                'name' => (string) $name,
                'active' => $state === 'active',
                'state' => $state ?? 'unknown',
            ];
        }

        return $services;
    }

    public static function formatBytes(float|int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = max(0, (float) $bytes);
        $index = 0;

        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        return number_format($value, $value >= 100 || $index === 0 ? 0 : 1).' '.$units[$index];
    }

    private function output(string $command, array $arguments = []): ?string
    {
        try {
            $process = new Process([$command, ...$arguments], timeout: 5);
            $process->run();

            if (! $process->isSuccessful()) {
                return null;
            }

            $output = trim($process->getOutput());

            return $output !== '' ? $output : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function version(string $command, array $arguments, string $pattern): string
    {
        $output = $this->output($command, $arguments);

        if ($output === null) {
            return 'not installed';
        }

        return preg_match($pattern, $output, $matches) === 1 ? $matches[1] : 'unknown';
    }

    private function osName(): string
    {
        $release = @file_get_contents('/etc/os-release');

        if (is_string($release) && preg_match('/^PRETTY_NAME="?([^"\n]+)"?$/m', $release, $matches) === 1) {
            return $matches[1];
        }

        return php_uname('s').' '.php_uname('r');
    }

    private function uptime(): string
    {
        $raw = @file_get_contents('/proc/uptime');

        if (! is_string($raw)) {
            return 'unknown';
        }

        $seconds = (int) explode(' ', trim($raw))[0];
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return trim(($days > 0 ? $days.'d ' : '').($days > 0 || $hours > 0 ? $hours.'h ' : '').$minutes.'m');
    }

    private function load(): string
    {
        $load = @sys_getloadavg();

        if (! is_array($load)) {
            return 'unknown';
        }

        return implode(' ', array_map(fn ($value) => number_format($value, 2), $load));
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function memory(): array
    {
        $raw = @file_get_contents('/proc/meminfo');

        if (! is_string($raw)) {
            return [0, 0];
        }

        $total = 0.0;
        $available = 0.0;

        foreach (explode("\n", $raw) as $line) {
            if (preg_match('/^MemTotal:\s+(\d+)/', $line, $matches) === 1) {
                $total = (float) $matches[1] * 1024;
            } elseif (preg_match('/^MemAvailable:\s+(\d+)/', $line, $matches) === 1) {
                $available = (float) $matches[1] * 1024;
            }
        }

        return [$total, $available];
    }
}
