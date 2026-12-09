<?php

namespace App\Services;

/**
 * Installs the small worker that runs the panel schedule every minute.
 *
 * Without it, queued host work never runs. The worker uses systemd when it is
 * there, and a cron file when it is not (containers often have no systemd).
 */
class HostWorker
{
    public function __construct(private readonly CommandRunner $runner) {}

    public function serviceName(): string
    {
        return (string) config('panel.worker.service', 'freenetly-worker');
    }

    public function unitPath(): string
    {
        return rtrim((string) config('panel.worker.unit_directory', '/etc/systemd/system'), '/')
            .'/'.$this->serviceName().'.service';
    }

    public function timerPath(): string
    {
        return rtrim((string) config('panel.worker.unit_directory', '/etc/systemd/system'), '/')
            .'/'.$this->serviceName().'.timer';
    }

    public function cronPath(): string
    {
        return (string) config('panel.worker.cron_file', '/etc/cron.d/freenetly');
    }

    public function cronLine(): string
    {
        return '* * * * * root cd '.base_path().' && '.PHP_BINARY.' artisan schedule:run >> /var/log/freenetly-worker.log 2>&1';
    }

    public function installed(): bool
    {
        return is_file($this->unitPath()) || is_file($this->cronPath());
    }

    /**
     * @return array{ok: bool, message: string, lines: array<int, string>}
     */
    public function install(): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return $this->result(false, 'The worker runs on a Linux host only.');
        }

        if ($this->canWriteSystemFiles() === false) {
            return $this->result(false, 'Run this as root: php artisan panel:host-worker');
        }

        file_put_contents($this->unitPath(), $this->unitFile());
        file_put_contents($this->timerPath(), $this->timerFile());

        $reload = $this->runner->run(['systemctl', 'daemon-reload']);

        if ($reload['exit'] === 0) {
            $this->runner->run(['systemctl', 'enable', '--now', $this->serviceName().'.timer']);

            return $this->result(true, 'The worker timer is on. It runs the panel schedule every minute.');
        }

        file_put_contents($this->cronPath(), $this->cronLine()."\n");
        chmod($this->cronPath(), 0644);

        return $this->result(true, 'systemd is not available here, so a cron file runs the schedule every minute.');
    }

    /**
     * @return array{ok: bool, message: string, lines: array<int, string>}
     */
    public function remove(): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return $this->result(false, 'The worker runs on a Linux host only.');
        }

        if ($this->canWriteSystemFiles() === false) {
            return $this->result(false, 'Run this as root: php artisan panel:host-worker --remove');
        }

        $this->runner->run(['systemctl', 'disable', '--now', $this->serviceName().'.timer']);

        foreach ([$this->unitPath(), $this->timerPath(), $this->cronPath()] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        $this->runner->run(['systemctl', 'daemon-reload']);

        return $this->result(true, 'The worker files were removed.');
    }

    /**
     * @return array{ok: bool, message: string, lines: array<int, string>}
     */
    public function status(): array
    {
        return $this->result(
            $this->installed(),
            $this->installed()
                ? 'The worker is installed. Host tasks run every minute.'
                : 'The worker is not installed. Queued host tasks stay pending.',
            [
                'Unit: '.$this->unitPath(),
                'Timer: '.$this->timerPath(),
                'Cron fallback: '.$this->cronPath(),
                'Cron line: '.$this->cronLine(),
            ],
        );
    }

    private function canWriteSystemFiles(): bool
    {
        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }

    private function unitFile(): string
    {
        return implode("\n", [
            '[Unit]',
            'Description=FreeNetly host task worker',
            'After=network.target',
            '',
            '[Service]',
            'Type=oneshot',
            'WorkingDirectory='.base_path(),
            'ExecStart='.PHP_BINARY.' '.base_path().'/artisan schedule:run',
            '',
        ]);
    }

    private function timerFile(): string
    {
        return implode("\n", [
            '[Unit]',
            'Description=Run the FreeNetly schedule every minute',
            '',
            '[Timer]',
            'OnBootSec=60',
            'OnUnitActiveSec=60',
            'Unit='.$this->serviceName().'.service',
            '',
            '[Install]',
            'WantedBy=timers.target',
            '',
        ]);
    }

    /**
     * @param  array<int, string>  $lines
     * @return array{ok: bool, message: string, lines: array<int, string>}
     */
    private function result(bool $ok, string $message, array $lines = []): array
    {
        return ['ok' => $ok, 'message' => $message, 'lines' => $lines];
    }
}
