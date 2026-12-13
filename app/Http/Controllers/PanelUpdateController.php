<?php

namespace App\Http\Controllers;

use App\Jobs\RunPanelTask;
use App\Models\PanelTask;
use App\Services\Audit;
use App\Services\GithubRelease;
use App\Services\PanelReleases;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class PanelUpdateController extends Controller
{
    public function index(PanelReleases $releases, GithubRelease $github): View
    {
        $list = [];
        $error = null;

        try {
            $list = $releases->list();
        } catch (Throwable $exception) {
            report($exception);
            $error = 'The release list cannot be read: '.$exception->getMessage();
        }

        return view('panel-update.index', [
            'version' => (string) config('panel.version'),
            'source' => (string) config('panel.update_source'),
            'github' => $github->page(),
            'releases' => $list,
            'error' => $error,
            'tasks' => PanelTask::whereIn('type', ['panel-update', 'panel-rollback'])->latest()->limit(5)->get(),
        ]);
    }

    public function store(Request $request, GithubRelease $github): RedirectResponse
    {
        $data = $request->validate([
            'source' => ['nullable', 'string', 'max:200'],
        ]);

        $chosen = trim((string) ($data['source'] ?? ''));
        $local = (string) config('panel.update_source');

        if ($chosen !== '') {
            // The page shows the download addresses. Anything else is refused,
            // so the panel cannot be told to read a file from another place.
            if (! $github->isDownload($chosen)) {
                return back()->with('error', 'The panel can download an update only from its own GitHub page.');
            }

            $source = $chosen;
        } elseif ($local !== '' && is_dir($local)) {
            $source = $local;
        } else {
            $source = $github->defaultSource();
        }

        if ($source === '') {
            return back()->with('error', 'There is no update address. Set PANEL_GITHUB_REPO or PANEL_UPDATE_SOURCE in the panel .env file.');
        }

        // The root helper runs the update in the queue. A running web request
        // would hit the PHP time limit and could start the update twice.
        $task = PanelTask::create([
            'type' => 'panel-update',
            'status' => PanelTask::STATUS_QUEUED,
            'payload' => ['source' => $source],
        ]);

        RunPanelTask::dispatch($task->id);

        Audit::log('panel.update', 'Queued a panel update from '.$source);

        return back()->with('status', 'The update is queued. This page shows the result when it is done.');
    }

    /**
     * Put one of the copies back. The database snapshot of that release comes
     * back too, and a copy of the current version is saved first.
     */
    public function rollback(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'release' => ['required', 'string', 'regex:/^panel-before-update-[0-9]{8}-[0-9]{6}\.tar\.gz$/'],
        ]);

        $task = PanelTask::create([
            'type' => 'panel-rollback',
            'status' => PanelTask::STATUS_QUEUED,
            'payload' => ['release' => $data['release']],
        ]);

        RunPanelTask::dispatch($task->id);

        Audit::log('panel.rollback', 'Queued a rollback to '.$data['release']);

        return back()->with('status', 'The rollback is queued. This page shows the result when it is done.');
    }
}
