<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HostTask;
use App\Models\Server;
use App\Services\HostTaskService;
use App\Services\HostWorker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HostTaskController extends Controller
{
    public function __construct(private readonly HostTaskService $tasks) {}

    public function index(Request $request, HostWorker $worker): Response
    {
        $status = (string) $request->query('status', '');
        $server = $request->integer('server');
        $staleHours = (int) config('panel.host.stale_hours', 1);
        $query = HostTask::query()->with(['website:id,domain', 'user:id,email', 'server:id,name'])->latest('id');

        if (in_array($status, ['pending', 'running', 'done', 'failed'], true)) {
            $query->where('status', $status);
        }

        if ($server > 0) {
            $query->where('server_id', $server);
        }

        return Inertia::render('admin/HostTasks', [
            'tasks' => $query->limit(150)->get()->map(fn (HostTask $task): array => [
                'id' => $task->id,
                'kind' => $task->kind,
                'label' => $task->label,
                'command' => $task->command,
                'status' => $task->status,
                'output' => $task->output,
                'attempts' => $task->attempts,
                'ranAt' => $task->ran_at?->format('M j, Y H:i'),
                'createdAt' => $task->created_at?->diffForHumans(),
                'waitingHours' => $task->status === 'pending' && $task->created_at !== null
                    ? (int) $task->created_at->diffInHours(now())
                    : null,
                'website' => $task->website?->domain,
                'account' => $task->user?->email,
                'server' => $task->server?->name,
            ])->values(),
            'filter' => $status,
            'filterServer' => $server > 0 ? $server : null,
            'servers' => Server::query()->orderBy('name')->get(['id', 'name'])->map(fn (Server $item): array => [
                'id' => $item->id,
                'name' => $item->name,
            ])->values(),
            'worker' => [
                'installed' => $worker->installed(),
                'command' => 'php artisan panel:host-worker',
                'cron' => $worker->cronLine(),
            ],
            'counts' => [
                'pending' => HostTask::query()->where('status', 'pending')->count(),
                'failed' => HostTask::query()->where('status', 'failed')->count(),
                'done' => HostTask::query()->where('status', 'done')->count(),
                'stuck' => HostTask::query()
                    ->where('status', 'pending')
                    ->where('created_at', '<=', now()->subHours($staleHours))
                    ->count(),
            ],
            'staleHours' => $staleHours,
            'hostApply' => (bool) config('panel.installer.apply_to_host'),
            'isRoot' => PHP_OS_FAMILY !== 'Windows' && function_exists('posix_geteuid') && posix_geteuid() === 0,
        ]);
    }

    public function run(Request $request, HostTask $task): RedirectResponse
    {
        $result = $this->tasks->run($task);

        return back()->with(
            $result->status === 'done' ? 'success' : 'error',
            $result->status === 'done'
                ? 'Task #'.$result->id.' finished.'
                : 'Task #'.$result->id.' is still pending: '.($result->output ?: 'no answer.'),
        );
    }

    public function retry(HostTask $task): RedirectResponse
    {
        $this->tasks->retry($task);

        return back()->with('success', 'Task #'.$task->id.' is back in the queue with a new try count.');
    }

    public function runAll(): RedirectResponse
    {
        $results = $this->tasks->runPending(50);
        $done = $results->where('status', 'done')->count();

        return back()->with(
            $done > 0 ? 'success' : 'error',
            $done.' of '.$results->count().' task(s) finished. Pending tasks need a root Linux host with PANEL_APPLY_TO_HOST=true.',
        );
    }
}
