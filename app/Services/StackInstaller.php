<?php

namespace App\Services;

use App\Enums\HostingStack;
use App\Enums\WebServerEngine;
use App\Models\ActivityLog;
use App\Models\ServerStack;
use App\Models\StackInstall;
use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

final class StackInstaller
{
    public function __construct(
        private readonly StackManager $stacks,
        private readonly ServiceProbe $probe,
        private readonly ConfigPublisher $publisher,
        private readonly PreflightInspector $preflight,
        private readonly HostExecutor $host,
        private readonly HostConfigWriter $configs,
        private readonly CommandRunner $runner,
    ) {}

    /**
     * Start an install for the panel. On a root Linux host the work runs in its
     * own process so the page can show progress; anywhere else it runs here.
     */
    public function start(): StackInstall
    {
        $active = StackInstall::query()
            ->where('status', StackInstall::STATUS_RUNNING)
            ->where('created_at', '>=', now()->subMinutes(5))
            ->latest('id')
            ->first();

        if ($active !== null) {
            return $active;
        }

        $install = $this->begin();

        if ($this->host->canManageHost() && $this->spawn($install)) {
            return $install->fresh();
        }

        return $this->execute($install);
    }

    /**
     * Run an install in the current process (the artisan command).
     */
    public function run(): StackInstall
    {
        return $this->execute($this->begin());
    }

    /**
     * Continue a record that was created by the panel.
     */
    public function resume(StackInstall $install): StackInstall
    {
        return $this->execute($install);
    }

    /**
     * Restore the previous stack record, website engines, PHP versions and the
     * host files that the install replaced.
     */
    public function rollbackTo(StackInstall $install): bool
    {
        $snapshot = $install->website_snapshot;

        if (! is_array($snapshot)) {
            return false;
        }

        DB::transaction(function () use ($snapshot): void {
            $this->restore($snapshot);
        });

        $restored = $this->configs->restore($install->id);

        if ($restored > 0) {
            $this->host->reloadServices();
        }

        ActivityLog::record('stack.rollback', 'Rolled back to the stack recorded before install #'.$install->id.'.', null, [
            'install' => $install->id,
            'files' => $restored,
        ]);

        return true;
    }

    private function begin(): StackInstall
    {
        $previous = $this->stacks->installed();
        $components = $this->components();

        return StackInstall::query()->create([
            'stack' => HostingStack::Hybrid,
            'method' => 'fast',
            'mode' => $previous === null ? 'install' : 'reinstall',
            'status' => StackInstall::STATUS_RUNNING,
            'stage' => 'Queued',
            'progress' => 0,
            'components' => array_map(static fn (array $component): string => $component['version'], $components),
            'php_versions' => [$this->stacks->runtimeVersion()],
            'steps' => [],
            'website_snapshot' => $this->snapshot($previous),
        ]);
    }

    private function spawn(StackInstall $install): bool
    {
        $php = $this->probe->path(['php']) ?? PHP_BINARY;

        return $this->runner->startDetached(
            [$php, base_path('artisan'), 'panel:install', '--install-id='.$install->id],
            storage_path('logs/install-'.$install->id.'.log'),
        );
    }

    private function execute(StackInstall $install): StackInstall
    {
        $install->update([
            'status' => StackInstall::STATUS_RUNNING,
            'stage' => 'Checking the server',
            'progress' => 5,
            'started_at' => $install->started_at ?? Carbon::now(),
        ]);

        $steps = [];
        $catalogue = HostingStack::Hybrid->componentCatalogue();
        $phpVersions = [$this->stacks->runtimeVersion()];

        $preflight = $this->preflight->inspect(array_keys($catalogue));
        $steps[] = $this->step('preflight', 'Server checks', $preflight['blocking'] ? 'failed' : 'ok', $preflight['summary']);
        $this->progress($install, $steps, 10, 'Server checks');

        if ($preflight['blocking']) {
            return $this->fail($install, $steps, 'Preflight checks failed, nothing was changed.');
        }

        $packages = $this->packagesStep($catalogue);
        $steps[] = $packages;
        $this->progress($install, $steps, 45, 'Installing packages');

        if ($packages['status'] === 'failed') {
            return $this->fail($install, $steps, 'The package install did not finish, so nothing was recorded.');
        }

        $this->probe->flush();

        $steps[] = $this->step('php', 'PHP runtime', 'ok', 'PHP '.$phpVersions[0].' is the runtime this panel provisions.');
        $this->progress($install, $steps, 50, 'PHP runtime');

        $certificates = $this->host->provisionCertificates();
        $steps[] = $this->step(
            'certificates',
            'TLS certificates',
            $certificates['status'],
            $certificates['detail'],
            $certificates['command'],
            $certificates['output'],
            $certificates['exit'],
        );
        $this->progress($install, $steps, 55, 'TLS certificates');

        if ($certificates['status'] === 'failed') {
            return $this->fail($install, $steps, 'A certificate could not be created, so no web server file was touched.');
        }

        try {
            $published = $this->publisher->publishAll();
            $steps[] = $this->step('generated', 'Virtual host files', 'ok', $published.' file set(s) generated in storage.');
        } catch (Throwable $exception) {
            $steps[] = $this->step('generated', 'Virtual host files', 'failed', $exception->getMessage());

            return $this->fail($install, $steps, 'The virtual host files could not be generated.');
        }

        $this->progress($install, $steps, 60, 'Generating virtual host files');

        $files = $this->publisher->hostFiles();
        $publish = $this->publishStep($install, $files);
        $steps[] = $publish;
        $this->progress($install, $steps, 70, 'Publishing to the host');

        if ($publish['status'] === 'failed') {
            $this->configs->restore($install->id);
            $this->host->reloadServices();

            return $this->fail($install, $steps, 'The host files could not be written, so the previous files were put back.');
        }

        $test = $this->host->testConfiguration();
        $steps[] = $this->step('test', 'Configuration test', $test['status'], $test['detail'], $test['command'], $test['output'], $test['exit']);
        $this->progress($install, $steps, 78, 'Testing the configuration');

        if ($test['status'] === 'failed') {
            $restored = $this->configs->restore($install->id);
            $this->host->reloadServices();
            $steps[] = $this->step('restore', 'Restore', $restored > 0 ? 'ok' : 'skipped', $restored.' host file(s) put back, the old configuration is live again.');

            return $this->fail($install, $steps, 'The configuration test failed, so the files were not activated.');
        }

        $reload = $this->host->reloadServices();
        $steps[] = $this->step('reload', 'Service reload', $reload['status'], $reload['detail'], $reload['command'], $reload['output'], $reload['exit']);

        $boot = $this->host->enableServices($this->services($catalogue));
        $steps[] = $this->step('boot', 'Start at boot', $boot['status'], $boot['detail'], $boot['command'], $boot['output'], $boot['exit']);
        $this->progress($install, $steps, 88, 'Reloading services');

        $verify = $this->host->verifySites(Website::query()->get());
        $steps[] = $this->step('verify', 'End-to-end check', $verify['status'], $verify['detail'], $verify['command'], $verify['output'], $verify['exit']);
        $this->progress($install, $steps, 92, 'Checking the sites');

        $components = $this->components(detect: true);

        try {
            [$converted, $realigned] = DB::transaction(function () use ($components, $phpVersions): array {
                $converted = Website::query()
                    ->where('engine', '!=', WebServerEngine::Hybrid->value)
                    ->update(['engine' => WebServerEngine::Hybrid->value]);

                $realigned = Website::query()
                    ->whereNotIn('php_version', $phpVersions)
                    ->update(['php_version' => $phpVersions[0]]);

                $record = $this->stacks->installed() ?? new ServerStack;
                $record->fill([
                    'stack' => HostingStack::Hybrid,
                    'method' => 'fast',
                    'components' => $components,
                    'php_versions' => $phpVersions,
                    'installed_at' => Carbon::now(),
                ])->save();

                return [$converted, $realigned];
            });
        } catch (Throwable $exception) {
            $snapshot = $install->website_snapshot;

            if (is_array($snapshot)) {
                DB::transaction(function () use ($snapshot): void {
                    $this->restore($snapshot);
                });
            }

            $restored = $this->configs->restore($install->id);
            $this->host->reloadServices();
            $steps[] = $this->step('rollback', 'Rollback', 'ok', 'Website mappings, the previous stack and '.$restored.' host file(s) were restored.');

            $install->update([
                'status' => StackInstall::STATUS_ROLLED_BACK,
                'steps' => $steps,
                'stage' => 'Rolled back',
                'progress' => 100,
                'finished_at' => Carbon::now(),
                'message' => $exception->getMessage(),
            ]);

            ActivityLog::record('stack.rolled_back', 'Hybrid install rolled back: '.$exception->getMessage());

            return $install->fresh();
        }

        $steps[] = $this->step(
            'record',
            'Stack recorded',
            'ok',
            $converted.' website(s) moved to the hybrid setup, '.$realigned.' PHP version(s) aligned to '.$phpVersions[0].'.',
        );

        $pending = count(array_filter($steps, static fn (array $step): bool => $step['status'] === 'pending'));
        $message = 'Apache + Nginx hybrid installed with '.count($components).' components.';

        if ($pending > 0) {
            $message .= ' '.$pending.' step(s) wait for an administrator.';
        }

        $install->update([
            'status' => StackInstall::STATUS_SUCCEEDED,
            'steps' => $steps,
            'components' => array_map(static fn (array $component): string => $component['version'], $components),
            'converted' => $converted,
            'realigned' => $realigned,
            'host_applied' => $this->host->canManageHost(),
            'stage' => 'Finished',
            'progress' => 100,
            'finished_at' => Carbon::now(),
            'message' => $message,
        ]);

        ActivityLog::record(
            'stack.'.$install->mode,
            'Apache + Nginx hybrid '.$install->mode.' completed.',
            null,
            ['converted' => $converted, 'realigned' => $realigned, 'pending' => $pending],
        );

        return $install->fresh();
    }

    /**
     * @param  array<string, array<string, mixed>>  $catalogue
     * @return array{key: string, label: string, status: string, detail: string, command?: string, output?: string, exit?: int}
     */
    private function packagesStep(array $catalogue): array
    {
        $present = 0;
        $pending = [];

        foreach ($catalogue as $definition) {
            if ($this->host->isPresent($definition)) {
                $present++;

                continue;
            }

            foreach (explode(' ', (string) $definition['package']) as $package) {
                if ($package !== '') {
                    $pending[] = $package;
                }
            }
        }

        if ($pending === []) {
            return $this->step('packages', 'OS packages', 'ok', $present.' component(s) already present on this host.');
        }

        $result = $this->host->installPackages(array_values(array_unique($pending)));

        return $this->step(
            'packages',
            'OS packages',
            $result['status'],
            $result['detail'].' ('.$present.' already present)',
            $result['command'],
            $result['output'],
            $result['exit'],
        );
    }

    /**
     * @param  array<string, string>  $files
     * @return array{key: string, label: string, status: string, detail: string}
     */
    private function publishStep(StackInstall $install, array $files): array
    {
        if ($files === []) {
            return $this->step('publish', 'Host files', 'skipped', 'No website exists yet, so there was nothing to publish.');
        }

        if (! $this->host->canManageHost()) {
            return $this->step(
                'publish',
                'Host files',
                'pending',
                count($files).' file(s) are ready in storage; copying them into /etc and enabling the sites needs root.',
            );
        }

        try {
            $this->configs->backup($install->id, $files);
            $applied = $this->configs->apply($files);

            return $this->step(
                'publish',
                'Host files',
                'ok',
                $applied['written'].' file(s) written, '.$applied['enabled'].' site link(s) enabled.',
            );
        } catch (Throwable $exception) {
            return $this->step('publish', 'Host files', 'failed', $exception->getMessage());
        }
    }

    /**
     * The service units that belong to the components present on this host.
     *
     * @param  array<string, array<string, mixed>>  $catalogue
     * @return array<int, string>
     */
    private function services(array $catalogue): array
    {
        $services = [];

        foreach ($catalogue as $definition) {
            if (! $this->host->isPresent($definition)) {
                continue;
            }

            foreach ((array) ($definition['service'] ?? []) as $service) {
                if (is_string($service) && $service !== '') {
                    $services[] = $service;
                }
            }
        }

        return $services;
    }

    /**
     * @return array<string, array{label: string, version: string, expected: string}>
     */
    private function components(bool $detect = false): array
    {
        $selected = [];

        foreach (HostingStack::Hybrid->componentCatalogue() as $key => $definition) {
            $expected = (string) $definition['version'];
            $detected = $detect ? $this->detectedVersion((string) $key, $definition) : null;

            $selected[$key] = [
                'label' => (string) $definition['label'],
                'version' => $detected ?? $expected,
                'expected' => $expected,
            ];
        }

        return $selected;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function detectedVersion(string $key, array $definition): ?string
    {
        $binaries = $definition['binaries'] ?? [];

        if ($key === 'php' || $binaries === []) {
            return null;
        }

        return $this->probe->version($binaries);
    }

    /**
     * @return array{key: string, label: string, status: string, detail: string, command: string|null, output: string|null, exit: int|null}
     */
    private function step(
        string $key,
        string $label,
        string $status,
        string $detail,
        ?string $command = null,
        ?string $output = null,
        ?int $exit = null,
    ): array {
        return array_filter([
            'key' => $key,
            'label' => $label,
            'status' => $status,
            'detail' => $detail,
            'command' => $command,
            'output' => $output,
            'exit' => $exit,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<int, array<string, mixed>>  $steps
     */
    private function progress(StackInstall $install, array $steps, int $progress, string $stage): void
    {
        $install->update(['steps' => $steps, 'progress' => $progress, 'stage' => $stage]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $steps
     */
    private function fail(StackInstall $install, array $steps, string $message): StackInstall
    {
        $install->update([
            'status' => StackInstall::STATUS_FAILED,
            'steps' => $steps,
            'stage' => 'Failed',
            'progress' => 100,
            'finished_at' => Carbon::now(),
            'message' => $message,
        ]);

        ActivityLog::record('stack.failed', 'Hybrid install failed: '.$message);

        return $install->fresh();
    }

    /**
     * @return array{websites: array<int, array{id: int, engine: string, php_version: string}>, stack: array<string, mixed>|null}
     */
    private function snapshot(?ServerStack $previous): array
    {
        return [
            'websites' => Website::query()
                ->get(['id', 'engine', 'php_version'])
                ->map(fn (Website $website): array => [
                    'id' => $website->id,
                    'engine' => $website->engine->value,
                    'php_version' => $website->php_version,
                ])
                ->all(),
            'stack' => $previous === null ? null : [
                'stack' => $previous->stack->value,
                'method' => $previous->method,
                'components' => $previous->components,
                'php_versions' => $previous->php_versions ?? [],
                'installed_at' => $previous->installed_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function restore(array $snapshot): void
    {
        /** @var array<int, array{id: int, engine: string, php_version: string}> $websites */
        $websites = $snapshot['websites'] ?? [];

        foreach ($websites as $row) {
            Website::query()->whereKey($row['id'])->update([
                'engine' => $row['engine'],
                'php_version' => $row['php_version'],
            ]);
        }

        /** @var array<string, mixed>|null $stack */
        $stack = $snapshot['stack'] ?? null;

        if ($stack === null) {
            ServerStack::query()->delete();

            return;
        }

        $record = ServerStack::query()->latest('id')->first() ?? new ServerStack;
        $record->fill([
            'stack' => HostingStack::from((string) $stack['stack']),
            'method' => (string) $stack['method'],
            'components' => $stack['components'],
            'php_versions' => $stack['php_versions'] ?? [],
            'installed_at' => isset($stack['installed_at']) ? Carbon::parse((string) $stack['installed_at']) : null,
        ])->save();
    }
}
