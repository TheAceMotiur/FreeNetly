<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\HostTaskService;
use App\Services\PatchStatus;
use App\Services\ServerHealth;
use App\Services\ServiceProbe;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HealthController extends Controller
{
    public function index(ServerHealth $health, ServiceProbe $probe, PatchStatus $patches): Response
    {
        return Inertia::render('admin/Health', [
            'server' => $health->payload(),
            'patches' => $patches->payload(),
            'services' => collect($probe->summary()['categories'] ?? [])
                ->flatMap(fn (array $category): array => collect($category['services'] ?? [])
                    ->map(fn (array $service): array => [
                        'key' => $service['key'],
                        'label' => $service['label'],
                        'installed' => $service['installed'],
                        'path' => $service['path'],
                    ])->all())
                ->filter(fn (array $service): bool => $service['installed'])
                ->values(),
        ]);
    }

    public function restart(Request $request, HostTaskService $tasks): RedirectResponse
    {
        $data = $request->validate([
            'service' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_.@-]+$/i', Rule::notIn(['sh', 'bash', 'php'])],
        ]);

        $service = (string) $data['service'];

        $task = $tasks->queue(
            $this->currentUser($request),
            'other',
            'Restart the service '.$service,
            'systemctl restart '.escapeshellarg($service),
        );

        return back()->with('success', 'Restart of '.$service.' queued as host task #'.$task->id.'.');
    }
}
