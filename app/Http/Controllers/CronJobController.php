<?php

namespace App\Http\Controllers;

use App\Models\CronJob;
use App\Models\Website;
use App\Services\Audit;
use App\Services\PanelHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class CronJobController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view($request->routeIs('admin.cron.*') ? 'admin.cron.index' : 'cron.index', [
            'jobs' => CronJob::with(['website', 'user'])
                ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->latest()
                ->get(),
            'websites' => Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->orderBy('domain')
                ->get(),
        ]);
    }

    public function store(Request $request, PanelHelper $helper): RedirectResponse
    {
        $data = $request->validate([
            'website_id' => ['nullable', 'integer', 'exists:websites,id'],
            'schedule' => ['required', 'string', 'max:100', 'regex:/^[0-9*\/,.\-]+(\s+[0-9*\/,.\-]+){4}$/'],
            'command' => ['required', 'string', 'max:1000', 'regex:/^[^\r\n]+$/'],
        ]);

        if (! $request->user()->isAdmin() && empty($data['website_id'])) {
            return back()->withInput()->with('error', 'Choose a website. The cron job runs as the user of that website.');
        }

        if (isset($data['website_id'])) {
            $site = Website::find($data['website_id']);
            abort_unless($site !== null && ($request->user()->isAdmin() || $site->user_id === $request->user()->id), 403);
        }

        $job = CronJob::create([
            'website_id' => $data['website_id'] ?? null,
            'user_id' => $request->user()->id,
            'schedule' => $data['schedule'],
            'command' => $data['command'],
            'enabled' => true,
        ]);

        try {
            $this->sync($job, $helper);
        } catch (RuntimeException $exception) {
            report($exception);
            $job->delete();

            return back()->withInput()->with('error', 'Could not save the cron job: '.$exception->getMessage());
        }

        Audit::log('cron.create', 'Added cron job for '.$job->runAs().': '.$job->schedule.' '.$job->command);

        return redirect()->route($this->indexRoute($request))->with('status', 'The cron job is saved.');
    }

    public function update(Request $request, CronJob $job, PanelHelper $helper): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $job->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'website_id' => ['nullable', 'integer', 'exists:websites,id'],
            'schedule' => ['required', 'string', 'max:100', 'regex:/^[0-9*\/,.\-]+(\s+[0-9*\/,.\-]+){4}$/'],
            'command' => ['required', 'string', 'max:1000', 'regex:/^[^\r\n]+$/'],
        ]);

        if (! $request->user()->isAdmin() && empty($data['website_id'])) {
            return back()->withInput()->with('error', 'Choose a website. The cron job runs as the user of that website.');
        }

        if (isset($data['website_id'])) {
            $site = Website::find($data['website_id']);
            abort_unless($site !== null && ($request->user()->isAdmin() || $site->user_id === $request->user()->id), 403);
        }

        $before = $job->only(['website_id', 'schedule', 'command']);

        $job->update([
            'website_id' => $data['website_id'] ?? null,
            'schedule' => $data['schedule'],
            'command' => $data['command'],
        ]);

        try {
            $this->sync($job, $helper);
        } catch (RuntimeException $exception) {
            report($exception);
            $job->update($before);

            return back()->with('error', 'Could not save the cron job: '.$exception->getMessage());
        }

        Audit::log('cron.update', 'Changed cron job '.$job->id.': '.$job->schedule.' '.$job->command);

        return redirect()->route($this->indexRoute($request))->with('status', 'The cron job is saved.');
    }

    public function toggle(Request $request, CronJob $job, PanelHelper $helper): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $job->user_id === $request->user()->id, 403);

        $job->update(['enabled' => ! $job->enabled]);

        try {
            $this->sync($job, $helper);
        } catch (RuntimeException $exception) {
            report($exception);
            $job->update(['enabled' => ! $job->enabled]);

            return back()->with('error', 'Could not change the cron job: '.$exception->getMessage());
        }

        Audit::log('cron.toggle', ($job->enabled ? 'Enabled' : 'Disabled').' cron job '.$job->id);

        return redirect()->route($this->indexRoute($request))->with('status', 'The cron job is '.($job->enabled ? 'enabled' : 'disabled').'.');
    }

    public function runNow(Request $request, CronJob $job, PanelHelper $helper): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $job->user_id === $request->user()->id, 403);

        try {
            $output = $helper->run('cron:run', (string) $job->id, $job->runAs(), $job->command);
        } catch (RuntimeException $exception) {
            report($exception);
            $job->update([
                'last_run_at' => now(),
                'last_exit_code' => -1,
                'last_output' => mb_substr($exception->getMessage(), 0, 20000),
            ]);

            return back()->with('error', 'The cron job could not run: '.$exception->getMessage());
        }

        $exit = 0;
        $text = $output;

        if (preg_match('/^exit=(-?[0-9]+)[^\S\r\n]*/', $output, $matches) === 1) {
            $exit = (int) $matches[1];
            $text = ltrim(substr($output, strlen($matches[0])), "\r\n");
        }

        $job->update([
            'last_run_at' => now(),
            'last_exit_code' => $exit,
            'last_output' => mb_substr($text, 0, 20000),
        ]);

        Audit::log('cron.run', 'Ran cron job '.$job->id.' now');

        if ($exit !== 0) {
            return back()->with('error', 'The cron job ended with exit code '.$exit.'. Read the output below.');
        }

        return back()->with('status', 'The cron job ran and ended with exit code 0.');
    }

    public function destroy(Request $request, CronJob $job, PanelHelper $helper): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $job->user_id === $request->user()->id, 403);

        try {
            $helper->run('cron:delete', (string) $job->id);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Could not remove the cron job: '.$exception->getMessage());
        }

        $job->delete();

        Audit::log('cron.delete', 'Deleted cron job '.$job->id);

        return redirect()->route($this->indexRoute($request))->with('status', 'The cron job is deleted.');
    }

    private function indexRoute(Request $request): string
    {
        return $request->routeIs('admin.cron.*') ? 'admin.cron.index' : 'cron.index';
    }

    private function sync(CronJob $job, PanelHelper $helper): void
    {
        $helper->run(
            'cron:set',
            (string) $job->id,
            $job->runAs(),
            $job->schedule,
            $job->command,
            $job->enabled ? '1' : '0',
        );
    }
}
