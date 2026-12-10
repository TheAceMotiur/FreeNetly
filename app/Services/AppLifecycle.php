<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Validation\ValidationException;

/**
 * The steps around an application: install packages, build assets, restart and
 * read the log. Each step is one host task, so a failure is visible.
 */
class AppLifecycle
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly WebsiteFileService $files,
    ) {}

    public function install(Website $website, User $actor): HostTask
    {
        $command = $this->requireApp($website)->app_install_command
            ?: ($website->runtime === 'node' ? 'npm install' : 'pip install -r requirements.txt');

        $website->forceFill(['app_status' => 'installing'])->save();

        return $this->queue($website, $actor, 'Install packages for '.$website->domain, $command);
    }

    public function build(Website $website, User $actor): HostTask
    {
        $command = $this->requireApp($website)->app_build_command
            ?: ($website->runtime === 'node' ? 'npm run build' : 'python -m compileall .');

        return $this->queue($website, $actor, 'Build '.$website->domain, $command);
    }

    public function restart(Website $website, User $actor): HostTask
    {
        $this->requireApp($website);
        $unit = $this->unit($website);
        $website->forceFill(['app_status' => 'restarting'])->save();

        return $this->queue($website, $actor, 'Restart '.$website->domain, 'systemctl restart '.$unit);
    }

    /**
     * @return array<int, string>
     */
    public function logs(Website $website, int $lines = 200): array
    {
        $path = storage_path('app/private/runtime/'.$website->domain.'/app.log');

        if (! is_file($path)) {
            return [];
        }

        return array_slice(file($path, FILE_IGNORE_NEW_LINES) ?: [], -max(1, $lines));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Website $website): array
    {
        $isApp = in_array($website->runtime, ['node', 'python'], true);

        return [
            'isApp' => $isApp,
            'runtime' => $website->runtime,
            'status' => $website->app_status,
            'port' => $website->app_port,
            'installCommand' => $website->app_install_command,
            'buildCommand' => $website->app_build_command,
            'unit' => $isApp ? $this->unit($website) : null,
            'logs' => $isApp ? $this->logs($website, 80) : [],
            'commands' => [
                'install' => $website->app_install_command ?: ($website->runtime === 'node' ? 'npm install' : 'pip install -r requirements.txt'),
                'build' => $website->app_build_command ?: ($website->runtime === 'node' ? 'npm run build' : 'python -m compileall .'),
            ],
        ];
    }

    private function requireApp(Website $website): Website
    {
        if (! in_array($website->runtime, ['node', 'python'], true)) {
            throw ValidationException::withMessages(['runtime' => 'This site does not run a Node.js or Python app.']);
        }

        return $website;
    }

    private function unit(Website $website): string
    {
        return 'freenetly-'.str_replace('.', '-', $website->domain);
    }

    private function queue(Website $website, User $actor, string $label, string $command): HostTask
    {
        $root = rtrim($this->files->root($website), '/');

        return $this->tasks->queue($actor, 'app', $label, [
            'cd '.escapeshellarg($root),
            $command,
        ], $website);
    }
}
