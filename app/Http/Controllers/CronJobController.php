<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CronJob;
use App\Models\Website;
use App\Services\CronJobService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CronJobController extends Controller
{
    public function __construct(private readonly CronJobService $cron) {}

    public function store(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $data = $this->validateJob($request);

        $website->user?->cronJobs()->create([
            'website_id' => $website->id,
            'label' => $data['label'],
            'schedule' => trim($data['schedule']),
            'command' => trim($data['command']),
            'enabled' => $request->boolean('enabled', true),
        ]);

        $this->log($request, 'cron.created', 'A cron job was added to '.$website->domain.'.', $website);

        return back()->with('success', 'Cron job added. Apply the crontab to install it on the host.');
    }

    public function update(Request $request, Website $website, CronJob $job): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        abort_unless($job->website_id === $website->id, 404);

        $data = $this->validateJob($request);

        $job->update([
            'label' => $data['label'],
            'schedule' => trim($data['schedule']),
            'command' => trim($data['command']),
            'enabled' => $request->boolean('enabled'),
        ]);

        $this->log($request, 'cron.updated', 'Cron job '.$job->label.' was changed.', $website);

        return back()->with('success', 'Cron job saved. Apply the crontab to install it on the host.');
    }

    public function destroy(Request $request, Website $website, CronJob $job): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        abort_unless($job->website_id === $website->id, 404);

        $label = $job->label;
        $job->delete();

        $this->log($request, 'cron.deleted', 'Cron job '.$label.' was removed.', $website);

        return back()->with('success', 'Cron job removed. Apply the crontab to install the change.');
    }

    public function apply(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $owner = $website->user;

        if ($owner === null) {
            return back()->with('error', 'This website has no account owner.');
        }

        $task = $this->cron->apply($owner);

        return back()->with('success', 'Crontab written. Host task #'.$task->id.' installs it when a root host runs the worker.');
    }

    /**
     * @return array{label: string, schedule: string, command: string}
     */
    private function validateJob(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'schedule' => ['required', 'string', 'max:80'],
            'command' => ['required', 'string', 'max:500'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        if (! $this->cron->validSchedule((string) $data['schedule'])) {
            throw ValidationException::withMessages([
                'schedule' => 'Use five cron fields, such as 0 3 * * * for 03:00 each day.',
            ]);
        }

        return $data;
    }

    private function authorizeWebsite(Request $request, Website $website): void
    {
        abort_unless($website->isVisibleTo($this->currentUser($request)), 403);
    }

    private function log(Request $request, string $action, string $description, Website $website): void
    {
        $user = $this->currentUser($request);

        ActivityLog::record($action, $description, $website, [], $user->email, $user->id);
    }
}
