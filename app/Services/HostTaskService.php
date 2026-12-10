<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\Server;
use App\Models\SslCertificate;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Every host change (DNS reload, mail map, certificate, crontab) becomes a
 * task. On a root Linux host the worker runs it. Anywhere else the task stays
 * pending with the exact command, so nothing is reported as done that is not.
 */
class HostTaskService
{
    public function __construct(
        private readonly CommandRunner $runner,
        private readonly CertificateInspector $certificates,
    ) {}

    /**
     * @param  array<int, string>|string  $command
     */
    public function queue(
        ?User $actor,
        string $kind,
        string $label,
        array|string $command,
        ?Website $website = null,
        ?Server $server = null,
    ): HostTask {
        return HostTask::create([
            'user_id' => $actor?->id,
            'website_id' => $website?->id,
            'server_id' => $server?->id ?? $this->serverIdFor($actor, $website),
            'kind' => $kind,
            'label' => $label,
            // One shell line, so the runner runs the steps in order.
            'command' => is_array($command) ? implode(' && ', $command) : $command,
            'status' => 'pending',
        ]);
    }

    public function run(HostTask $task): HostTask
    {
        $max = (int) config('panel.host.max_attempts', 5);

        if ($task->attempts >= $max) {
            return $this->recordFailure($task, 'The task reached its limit of '.$max.' tries. Retry it to run again.');
        }

        if (! config('panel.installer.apply_to_host')) {
            return $this->fail($task, 'Host apply is turned off. Set PANEL_APPLY_TO_HOST=true to run it.');
        }

        if (PHP_OS_FAMILY === 'Windows') {
            return $this->fail($task, 'Host commands run on a Linux host only.');
        }

        if (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
            return $this->fail($task, 'The panel must run as root to change the host.');
        }

        $task->increment('attempts');
        $task->update(['status' => 'running']);

        $result = $this->runner->runLine($task->command);

        $task->update([
            'status' => $result['exit'] === 0 ? 'done' : 'failed',
            'exit_code' => $result['exit'],
            'output' => $result['output'],
            'ran_at' => now(),
        ]);

        if ($task->kind === 'ssl' && $task->website instanceof Website) {
            if ($result['exit'] === 0) {
                $this->certificates->sync($task->website);
            } else {
                SslCertificate::query()->where('website_id', $task->website->id)->update([
                    'status' => 'failed',
                    'last_error' => Str::limit($result['output'], 1000),
                ]);
            }
        }

        if ($result['exit'] === 0) {
            app(HostResults::class)->ingest($task);
        } else {
            $this->notify($task);
        }

        return $task->refresh();
    }

    /**
     * Mark a task as failed, keep the reason, and tell the account holder once.
     */
    public function recordFailure(HostTask $task, string $reason): HostTask
    {
        $task->forceFill([
            'status' => 'failed',
            'output' => Str::limit($reason, 4000, ''),
            'ran_at' => now(),
        ])->save();

        $this->notify($task);

        return $task->refresh();
    }

    /**
     * Put a failed task back in the queue and reset its try count.
     */
    public function retry(HostTask $task): HostTask
    {
        $task->forceFill([
            'status' => 'pending',
            'attempts' => 0,
            'exit_code' => null,
            'output' => null,
            'notified_at' => null,
        ])->save();

        return $task->refresh();
    }

    /**
     * One note per task, so a repeated failure does not fill the inbox.
     */
    private function notify(HostTask $task): void
    {
        $task->refresh();

        if ($task->notified_at !== null) {
            return;
        }

        $owner = $task->user ?? $task->website?->user;
        $task->forceFill(['notified_at' => now()])->save();

        if ($owner instanceof User) {
            app(PanelMailer::class)->hostTaskFailed($owner, $task);
        }
    }

    /**
     * @return Collection<int, HostTask>
     */
    public function runPending(int $limit = 20, ?int $serverId = null): Collection
    {
        $tasks = $this->pendingQuery($serverId)->limit($limit)->get();

        return $tasks->map(fn (HostTask $task): HostTask => $this->run($task));
    }

    /**
     * @return Collection<int, HostTask>
     */
    public function pending(?int $serverId = null): Collection
    {
        return $this->pendingQuery($serverId)->get();
    }

    /**
     * Pending tasks that waited longer than the given hours. A task that waits
     * is not done, and the customer must see that instead of "queued".
     *
     * @return Collection<int, HostTask>
     */
    public function stale(int $hours = 1): Collection
    {
        return HostTask::query()
            ->where('status', 'pending')
            ->where('created_at', '<=', now()->subHours(max(1, $hours)))
            ->orderBy('id')
            ->get();
    }

    public function hasPending(Website $website, string $kind): bool
    {
        return HostTask::query()
            ->where('website_id', $website->id)
            ->where('kind', $kind)
            ->where('status', 'pending')
            ->exists();
    }

    /**
     * @return Builder<HostTask>
     */
    private function pendingQuery(?int $serverId): Builder
    {
        return HostTask::query()
            ->where('status', 'pending')
            ->when($serverId !== null, fn (Builder $query) => $query->where('server_id', $serverId))
            ->orderBy('id');
    }

    private function serverIdFor(?User $actor, ?Website $website): ?int
    {
        $owner = $website?->user ?? $actor;

        return $owner?->server_id ?? Server::default()?->id;
    }

    private function fail(HostTask $task, string $reason): HostTask
    {
        $task->update(['status' => 'pending', 'output' => $reason.' Task kept for a root host.']);

        return $task->refresh();
    }
}
