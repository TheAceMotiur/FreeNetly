<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * What the host needs for its own updates: a pending reboot, the size of the
 * package list and the last unattended-upgrades line. A value the host does
 * not expose stays null instead of a made-up number.
 */
class PatchStatus
{
    /**
     * @return array{available: bool, rebootRequired: bool, pending: int|null, security: int|null, kernel: string, unattended: string|null, checkedAt: string}
     */
    public function payload(): array
    {
        return [
            'available' => $this->linux(),
            'rebootRequired' => $this->rebootRequired(),
            'pending' => $this->pending(),
            'security' => $this->security(),
            'kernel' => php_uname('r'),
            'unattended' => $this->unattended(),
            'checkedAt' => now()->format('M j, Y H:i'),
        ];
    }

    public function rebootRequired(): bool
    {
        return is_file('/var/run/reboot-required') || is_file('/run/reboot-required');
    }

    public function pending(): ?int
    {
        if (! $this->linux()) {
            return null;
        }

        return Cache::remember('panel.patches.pending', 3600, function (): ?int {
            $list = $this->upgradable();

            return $list === [] ? null : count($list);
        });
    }

    public function security(): ?int
    {
        if (! $this->linux()) {
            return null;
        }

        $list = $this->upgradable();

        if ($list === []) {
            return null;
        }

        return count(array_filter($list, static fn (string $line): bool => str_contains($line, '-security')));
    }

    /**
     * @return array<int, string>
     */
    private function upgradable(): array
    {
        if (! function_exists('shell_exec')) {
            return [];
        }

        $output = @shell_exec('apt list --upgradable 2>/dev/null');

        if (! is_string($output) || trim($output) === '') {
            return [];
        }

        $rows = array_values(array_filter(
            preg_split('/\R/', $output) ?: [],
            static fn (string $line): bool => ! str_contains($line, 'Listing...') && trim($line) !== '',
        ));

        return $rows;
    }

    private function unattended(): ?string
    {
        $path = '/var/log/unattended-upgrades/unattended-upgrades.log';

        if (! is_readable($path)) {
            return null;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES) ?: [];

        return $lines === [] ? null : (string) end($lines);
    }

    private function linux(): bool
    {
        return PHP_OS_FAMILY === 'Linux';
    }
}
