<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ServerStack;
use App\Models\StackInstall;
use App\Models\Website;
use App\Services\ConfigPublisher;
use App\Services\PackageCatalog;
use App\Services\StackHealth;
use App\Services\StackInstaller;
use App\Services\StackManager;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class InstallerController extends Controller
{
    public function index(
        StackManager $stacks,
        PackageCatalog $catalog,
        StackHealth $health,
    ): Response {
        $engineCounts = Website::query()
            ->selectRaw('engine, count(*) as total')
            ->groupBy('engine')
            ->pluck('total', 'engine')
            ->map(static fn (mixed $total): int => (int) $total)
            ->all();

        return Inertia::render('installer/Index', [
            'stack' => $catalog->stack(),
            'current' => $stacks->payload(),
            'health' => $health->report(),
            'websiteCount' => Website::query()->count(),
            'engineCounts' => $engineCounts,
            'mismatchCount' => Website::query()
                ->where('engine', '!=', $stacks->engineValues()[0])
                ->count(),
            'lastInstall' => $this->installPayload(StackInstall::query()->latest('id')->first()),
        ]);
    }

    public function store(StackManager $stacks): RedirectResponse
    {
        $result = $stacks->install();
        $install = $result['install'];

        if ($install->running()) {
            return to_route('installer.index')->with(
                'success',
                'The installer is running. This page shows each step while it works.',
            );
        }

        if (! $install->succeeded()) {
            return to_route('installer.index')->with(
                'error',
                $result['install']->message ?? 'The install did not complete.',
            );
        }

        $message = 'Apache + Nginx hybrid was installed.';

        if ($result['converted'] > 0) {
            $message .= ' '.$result['converted'].' existing '.str('website')->plural($result['converted']).' moved onto it.';
        }

        if ($result['realigned'] > 0) {
            $message .= ' '.$result['realigned'].' site(s) aligned to PHP '.$stacks->runtimeVersion().'.';
        }

        if (! $install->host_applied) {
            $message .= ' The host steps are queued: run the installer as root to apply them.';
        }

        return to_route('installer.index')->with('success', $message);
    }

    public function regenerate(ConfigPublisher $publisher): RedirectResponse
    {
        $count = $publisher->publishAll();

        ActivityLog::record('configs.regenerated', $count.' virtual host file(s) regenerated.');

        return to_route('installer.index')->with('success', $count.' configuration file(s) regenerated in storage/app/private/generated.');
    }

    public function rollback(StackInstall $install, StackInstaller $installer): RedirectResponse
    {
        if (! $installer->rollbackTo($install)) {
            return to_route('installer.index')->with('error', 'That install has no snapshot to roll back to.');
        }

        return to_route('installer.index')->with('success', 'Restored the stack and website mappings from install #'.$install->id.'.');
    }

    public function destroy(): RedirectResponse
    {
        $record = ServerStack::query()->latest('id')->first();

        if ($record === null) {
            return to_route('installer.index')->with('error', 'No stack is installed.');
        }

        ServerStack::query()->delete();

        ActivityLog::record('stack.uninstalled', 'Apache + Nginx hybrid was uninstalled from the panel.');

        return to_route('installer.index')->with(
            'success',
            'The panel forgot the hybrid stack. Packages, web server files, certificates and data stay on disk, so the sites keep serving.',
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function installPayload(?StackInstall $install): ?array
    {
        if ($install === null) {
            return null;
        }

        return [
            'id' => $install->id,
            'label' => $install->stack->label(),
            'mode' => $install->mode,
            'method' => $install->method,
            'status' => $install->status,
            'message' => $install->message,
            'converted' => $install->converted,
            'realigned' => $install->realigned,
            'progress' => $install->progress,
            'stage' => $install->stage,
            'running' => $install->running(),
            'hostApplied' => $install->host_applied,
            'logPath' => 'storage/logs/install-'.$install->id.'.log',
            'createdAt' => $install->created_at?->format('M j, Y g:i A'),
            'finishedAt' => $install->finished_at?->format('M j, Y g:i A'),
            'steps' => $install->steps,
        ];
    }
}
