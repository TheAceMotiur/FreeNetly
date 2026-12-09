<?php

namespace App\Services;

use App\Enums\HostingStack;

final class PreflightInspector
{
    public function __construct(private readonly ServiceProbe $probe) {}

    /**
     * @param  array<int, string>  $componentKeys
     * @return array{checks: array<int, array{key: string, label: string, status: string, detail: string}>, blocking: bool, summary: string}
     */
    public function inspect(array $componentKeys): array
    {
        $checks = [];

        $checks[] = $this->check(
            'os',
            'Operating system',
            PHP_OS_FAMILY === 'Linux' ? 'ok' : 'warn',
            PHP_OS_FAMILY === 'Linux'
                ? 'Linux host, services can be managed with systemd.'
                : PHP_OS_FAMILY.' host: packages, ports and reloads are recorded but not applied.',
        );

        $checks[] = $this->check(
            'elevation',
            'Privileges',
            $this->probe->isElevated() ? 'ok' : 'warn',
            $this->probe->isElevated()
                ? 'Running as root, the installer can change the host.'
                : 'Not running as root: package install, host files and reloads are queued for an administrator.',
        );

        $manager = $this->probe->packageManager();
        $checks[] = $this->check(
            'package-manager',
            'Package manager',
            $manager === null ? 'warn' : 'ok',
            $manager === null
                ? 'No apt-get, dnf, apk, brew or winget found on PATH.'
                : $manager['name'].' detected, installs run as '.$manager['user'].'.',
        );

        $checks[] = $this->check(
            'storage',
            'Storage writable',
            is_writable(storage_path()) ? 'ok' : 'fail',
            is_writable(storage_path())
                ? 'storage/ accepts generated configuration and receipts.'
                : 'storage/ is not writable, generated configuration cannot be saved.',
        );

        $catalogue = HostingStack::Hybrid->componentCatalogue();
        $minimum = (int) config('panel.installer.minimum_free_mb', 1024);
        $packageMb = 0;
        $queued = 0;

        foreach ($componentKeys as $key) {
            $definition = $catalogue[$key] ?? null;

            if ($definition === null || $this->probe->detect($definition) !== null) {
                continue;
            }

            $packageMb += (int) ($definition['size_mb'] ?? 0);
            $queued++;
        }

        $required = $minimum + $packageMb;
        $free = @disk_free_space(base_path());
        $freeMb = $free === false ? null : (int) round($free / 1024 / 1024);

        $checks[] = $this->check(
            'disk',
            'Free disk space',
            $freeMb === null ? 'warn' : ($freeMb < $required ? 'fail' : 'ok'),
            $freeMb === null
                ? 'Free space could not be measured.'
                : $freeMb.' MB free, about '.$required.' MB needed ('.$minimum.' MB base plus '.$packageMb.' MB for '.$queued.' queued package set(s)).',
        );

        foreach ($componentKeys as $key) {
            $definition = $catalogue[$key] ?? null;

            if ($definition === null || ! isset($definition['port'])) {
                continue;
            }

            $port = (int) $definition['port'];
            $inUse = $this->probe->portOpen($port);

            $checks[] = $this->check(
                'port-'.$port,
                $definition['label'].' port '.$port,
                $inUse ? 'warn' : 'ok',
                $inUse
                    ? 'TCP '.$port.' is already answering on 127.0.0.1, an existing service may be running.'
                    : 'TCP '.$port.' is free.',
            );
        }

        $blocking = count(array_filter($checks, static fn (array $check): bool => $check['status'] === 'fail')) > 0;
        $ok = count(array_filter($checks, static fn (array $check): bool => $check['status'] === 'ok'));
        $warnings = count($checks) - $ok;

        return [
            'checks' => $checks,
            'blocking' => $blocking,
            'summary' => $blocking
                ? $ok.' ok · '.$warnings.' need attention, resolving the failures is required'
                : $ok.' ok · '.$warnings.' warning(s)',
        ];
    }

    /**
     * @return array{key: string, label: string, status: string, detail: string}
     */
    private function check(string $key, string $label, string $status, string $detail): array
    {
        return ['key' => $key, 'label' => $label, 'status' => $status, 'detail' => $detail];
    }
}
