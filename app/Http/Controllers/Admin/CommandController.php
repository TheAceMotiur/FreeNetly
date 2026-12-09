<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StackInstall;
use Inertia\Inertia;
use Inertia\Response;

class CommandController extends Controller
{
    /**
     * The installer records a step it could not run as pending, skipped or
     * failed. This page shows those steps with the command to paste on the host.
     */
    public function __invoke(): Response
    {
        $install = StackInstall::query()->latest('id')->first();
        $steps = $install?->steps ?? [];

        $commands = collect($steps)
            ->filter(fn (array $step): bool => in_array($step['status'] ?? '', ['pending', 'skipped', 'failed'], true))
            ->values()
            ->map(fn (array $step, int $index): array => [
                'id' => $index,
                'key' => $step['key'] ?? 'step',
                'label' => $step['label'] ?? 'Step',
                'status' => $step['status'] ?? 'pending',
                'detail' => $step['detail'] ?? '',
                'command' => $step['command'] ?? null,
            ])
            ->all();

        return Inertia::render('admin/Commands', [
            'install' => $install === null ? null : [
                'id' => $install->id,
                'status' => $install->status,
                'hostApplied' => $install->host_applied,
                'createdAt' => $install->created_at?->format('M j, Y g:i A'),
                'message' => $install->message,
            ],
            'commands' => $commands,
            'reloadCommand' => 'nginx -t && systemctl reload nginx && apache2ctl configtest && systemctl reload apache2',
        ]);
    }
}
