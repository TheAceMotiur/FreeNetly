<?php

namespace App\Services;

use App\Enums\ResourceStatus;
use App\Enums\WebServerEngine;
use App\Models\Website;
use Illuminate\Support\Collection;

/**
 * Runs the host side of an install: packages, certificates, config tests,
 * reloads, boot services and the end-to-end site check.
 *
 * When the panel is not root on Linux nothing runs. Every method then returns
 * a "pending" result with the exact command, so the receipt stays honest.
 */
final class HostExecutor
{
    public function __construct(
        private readonly CommandRunner $runner,
        private readonly ServiceProbe $probe,
        private readonly CertificateProvisioner $certificates,
    ) {}

    public function canManageHost(): bool
    {
        return (bool) config('panel.installer.apply_to_host', true)
            && PHP_OS_FAMILY === 'Linux'
            && $this->probe->isElevated();
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public function isPresent(array $definition): bool
    {
        return $this->probe->detect($definition) !== null;
    }

    /**
     * @param  array<int, string>  $packages
     * @return array{status: string, detail: string, command: string|null, output: string|null, exit: int|null}
     */
    public function installPackages(array $packages): array
    {
        $manager = $this->probe->packageManager();
        $command = $manager === null
            ? 'install '.implode(' ', $packages)
            : $manager['install'].' '.implode(' ', $packages);

        if (! $this->canManageHost()) {
            return $this->result('pending', count($packages).' package(s) queued: '.$command.'. Run it as root, then install again.');
        }

        if ($manager === null) {
            return $this->result('pending', 'No package manager was found. Install these by hand: '.implode(' ', $packages).'.');
        }

        $run = $this->runner->run(
            [...explode(' ', $manager['install']), ...$packages],
            900.0,
            $manager['name'] === 'apt' ? ['DEBIAN_FRONTEND' => 'noninteractive', 'NEEDRESTART_SUSPEND' => '1'] : [],
        );

        return $run['exit'] === 0
            ? $this->result('ok', count($packages).' package(s) installed.', $run)
            : $this->result('failed', 'The package install stopped with exit code '.($run['exit'] ?? 'unknown').'.', $run);
    }

    /**
     * @return array{status: string, detail: string, command: string|null, output: string|null, exit: int|null}
     */
    public function provisionCertificates(): array
    {
        $websites = Website::query()->where('ssl_enabled', true)->get();

        if ($websites->isEmpty()) {
            return $this->result('skipped', 'No website uses SSL yet.');
        }

        if (! $this->canManageHost()) {
            return $this->result(
                'pending',
                $websites->count().' certificate(s) queued: a self-signed certificate for every SSL site is created when the installer runs as root.',
            );
        }

        $created = 0;
        $kept = 0;
        $failures = [];
        $run = [];

        foreach ($websites as $website) {
            $certificate = $this->certificates->ensure($website);

            if ($certificate['status'] === 'created') {
                $created++;
            } elseif ($certificate['status'] === 'kept') {
                $kept++;
            } else {
                $failures[] = $website->domain;
            }

            if ($certificate['command'] !== null) {
                $run = [
                    'command' => $certificate['command'],
                    'output' => $certificate['output'],
                    'exit' => $certificate['exit'],
                ];
            }
        }

        if ($failures !== []) {
            return $this->result('failed', 'No certificate was created for '.implode(', ', $failures).'.', $run);
        }

        return $this->result('ok', $created.' certificate(s) created, '.$kept.' already in place.', $run);
    }

    /**
     * Check that the web servers accept the new files. Nothing is reloaded
     * when this fails.
     *
     * @return array{status: string, detail: string, command: string|null, output: string|null, exit: int|null}
     */
    public function testConfiguration(): array
    {
        if (! $this->canManageHost()) {
            return $this->result('pending', 'nginx -t and the Apache config test run when the installer has root.');
        }

        $commands = [];
        $nginx = $this->probe->path(['nginx']);

        if ($nginx !== null) {
            $commands[] = [$nginx, '-t'];
        }

        $apache = $this->probe->path(['apache2ctl', 'apachectl', 'httpd']);

        if ($apache !== null) {
            $commands[] = [$apache, 'configtest'];
        }

        if ($commands === []) {
            return $this->result('warn', 'No web server binary was found, the configuration was not tested.');
        }

        $output = [];
        $failed = null;

        foreach ($commands as $command) {
            $run = $this->runner->run($command, 30.0);
            $output[] = $run['command'].': '.($run['output'] === '' ? 'no output' : $run['output']);

            if ($run['exit'] !== 0) {
                $failed = $run;
            }
        }

        $combined = ['command' => implode(' && ', array_column($commands, 0)), 'output' => implode("\n", $output), 'exit' => $failed['exit'] ?? 0];

        return $failed === null
            ? $this->result('ok', 'Nginx and Apache accepted the new files.', $combined)
            : $this->result('failed', 'The configuration test failed, the files were not reloaded.', $combined);
    }

    /**
     * @return array{status: string, detail: string, command: string|null, output: string|null, exit: int|null}
     */
    public function reloadServices(): array
    {
        if (! $this->canManageHost()) {
            return $this->result('pending', WebServerEngine::Hybrid->restartCommand().' is queued for an administrator.');
        }

        $commands = array_values(array_filter([
            $this->probe->path(['nginx']) === null ? null : $this->reloadCommandFor('nginx'),
            $this->probe->path(['apache2', 'httpd', 'apache2ctl']) === null ? null : $this->reloadCommandFor('apache2'),
        ]));

        if ($commands === []) {
            return $this->result('warn', 'Neither Nginx nor Apache is installed, there was nothing to reload.');
        }

        $output = [];
        $failed = null;

        foreach ($commands as $command) {
            $run = $this->runner->run($command, 60.0);
            $output[] = $run['command'].': '.($run['output'] === '' ? 'no output' : $run['output']);

            if ($run['exit'] !== 0) {
                $failed = $run;
            }
        }

        $combined = ['command' => implode(' && ', array_map(fn (array $command): string => $this->runner->describe($command), $commands)), 'output' => implode("\n", $output), 'exit' => $failed['exit'] ?? 0];

        return $failed === null
            ? $this->result('ok', 'Nginx and Apache reloaded with the new files.', $combined)
            : $this->result('failed', 'A web server did not reload.', $combined);
    }

    /**
     * @param  array<int, string>  $services
     * @return array{status: string, detail: string, command: string|null, output: string|null, exit: int|null}
     */
    public function enableServices(array $services): array
    {
        $services = array_values(array_unique(array_filter($services)));

        if ($services === []) {
            return $this->result('skipped', 'No service was found to enable.');
        }

        if (! $this->canManageHost()) {
            return $this->result('pending', 'Starting '.implode(', ', $services).' at boot is queued for an administrator.');
        }

        $started = 0;
        $skipped = [];
        $failed = [];
        $run = [];

        foreach ($services as $service) {
            $command = $this->bootCommandFor($service);

            if ($command === null) {
                $skipped[] = $service;

                continue;
            }

            $run = $this->runner->run($command, 60.0);

            if ($run['exit'] === 0) {
                $started++;
            } else {
                $failed[] = $service;
            }
        }

        if ($failed !== []) {
            return $this->result('failed', 'These services did not start: '.implode(', ', $failed).'.', $run);
        }

        $detail = $started.' service(s) enabled and started';

        if ($skipped !== []) {
            $detail .= ', no unit found for '.implode(', ', $skipped);
        }

        return $this->result('ok', $detail.'.', $run);
    }

    /**
     * @param  Collection<int, Website>  $websites
     * @return array{status: string, detail: string, command: string|null, output: string|null, exit: int|null}
     */
    public function verifySites(Collection $websites): array
    {
        if ($websites->isEmpty()) {
            return $this->result('skipped', 'No website exists yet, so there was nothing to call.');
        }

        if (! $this->canManageHost()) {
            return $this->result('pending', 'The end-to-end call runs through Nginx when the installer has root.');
        }

        $curl = $this->probe->path(['curl']);

        if ($curl === null) {
            return $this->result('warn', 'curl is not on PATH, the chain was not called.');
        }

        $active = $websites
            ->filter(static fn (Website $website): bool => $website->status === ResourceStatus::Active)
            ->take(10);

        if ($active->isEmpty()) {
            return $this->result('skipped', 'Every website is suspended, so nothing was called.');
        }

        $passed = 0;
        $failures = [];
        $run = [];

        foreach ($active as $website) {
            $run = $this->runner->run([
                $curl, '-s', '-o', '/dev/null', '-k', '-w', '%{http_code}',
                '--max-time', '5',
                '-H', 'Host: '.$website->domain,
                ($website->ssl_enabled ? 'https' : 'http').'://127.0.0.1/',
            ], 15.0);

            $code = (int) trim($run['output']);

            if ($code > 0 && $code < 500) {
                $passed++;
            } else {
                $failures[] = $website->domain.' ('.($code === 0 ? 'no answer' : $code).')';
            }
        }

        if ($failures !== []) {
            return $this->result('failed', $passed.' of '.$active->count().' site(s) answered; '.implode(', ', $failures).' did not.', $run);
        }

        return $this->result('ok', $passed.' of '.$active->count().' site(s) answered through Nginx, Apache and PHP-FPM.', $run);
    }

    /**
     * Create the certificate a new SSL website points at.
     */
    public function ensureCertificate(Website $website): ?string
    {
        if (! $website->ssl_enabled || ! $this->canManageHost()) {
            return null;
        }

        $certificate = $this->certificates->ensure($website);

        return $certificate['status'] === 'failed' ? $certificate['detail'] : null;
    }

    /**
     * @return array<int, string>|null
     */
    private function reloadCommandFor(string $service): ?array
    {
        if ($this->hasSystemd()) {
            return ['systemctl', 'reload', $service];
        }

        return is_file('/etc/init.d/'.$service) ? ['/etc/init.d/'.$service, 'reload'] : null;
    }

    /**
     * @return array<int, string>|null
     */
    private function bootCommandFor(string $service): ?array
    {
        if ($this->hasSystemd()) {
            return ['systemctl', 'enable', '--now', $service];
        }

        return is_file('/etc/init.d/'.$service) ? ['/etc/init.d/'.$service, 'start'] : null;
    }

    private function hasSystemd(): bool
    {
        return is_dir('/run/systemd/system');
    }

    /**
     * @param  array{command: string, exit: int|null, output: string}  $run
     * @return array{status: string, detail: string, command: string|null, output: string|null, exit: int|null}
     */
    private function result(string $status, string $detail, array $run = []): array
    {
        return [
            'status' => $status,
            'detail' => $detail,
            'command' => $run['command'] ?? null,
            'output' => $run['output'] ?? null,
            'exit' => $run['exit'] ?? null,
        ];
    }
}
