<?php

namespace App\Services;

/**
 * Reads what this machine can tell the panel about itself. A value the host
 * does not expose stays null instead of a made-up number.
 */
class ServerHealth
{
    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'host' => gethostname() ?: 'localhost',
            'os' => PHP_OS_FAMILY,
            'php' => PHP_VERSION,
            'load' => $this->load(),
            'memory' => $this->memory(),
            'disk' => $this->disk(),
            'uptime' => $this->uptime(),
            'checkedAt' => now()->format('M j, Y H:i'),
        ];
    }

    /**
     * @return array{1: float, 5: float, 15: float}|null
     */
    private function load(): ?array
    {
        if (! function_exists('sys_getloadavg')) {
            return null;
        }

        $load = sys_getloadavg();

        return is_array($load) ? ['1' => $load[0], '5' => $load[1], '15' => $load[2]] : null;
    }

    /**
     * @return array{total_mb: int, free_mb: int, used_percent: int}|null
     */
    private function memory(): ?array
    {
        $file = '/proc/meminfo';

        if (! is_readable($file)) {
            return null;
        }

        $text = (string) file_get_contents($file);
        preg_match('/MemTotal:\s+(\d+)/', $text, $total);
        preg_match('/MemAvailable:\s+(\d+)/', $text, $available);

        if (! isset($total[1], $available[1])) {
            return null;
        }

        $totalMb = (int) round(((int) $total[1]) / 1024);
        $freeMb = (int) round(((int) $available[1]) / 1024);

        return [
            'total_mb' => $totalMb,
            'free_mb' => $freeMb,
            'used_percent' => $totalMb > 0 ? (int) round((($totalMb - $freeMb) / $totalMb) * 100) : 0,
        ];
    }

    /**
     * @return array{total_gb: int, free_gb: int, used_percent: int}|null
     */
    private function disk(): ?array
    {
        $total = @disk_total_space('/');
        $free = @disk_free_space('/');

        if (! is_float($total) || ! is_float($free) || $total <= 0) {
            return null;
        }

        return [
            'total_gb' => (int) round($total / 1073741824),
            'free_gb' => (int) round($free / 1073741824),
            'used_percent' => (int) round((($total - $free) / $total) * 100),
        ];
    }

    private function uptime(): ?string
    {
        if (! is_readable('/proc/uptime')) {
            return null;
        }

        $seconds = (int) (float) (explode(' ', (string) file_get_contents('/proc/uptime'))[0] ?? 0);

        if ($seconds <= 0) {
            return null;
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);

        return $days.'d '.$hours.'h';
    }
}
