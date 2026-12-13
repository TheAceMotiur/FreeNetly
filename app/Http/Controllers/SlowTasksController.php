<?php

namespace App\Http\Controllers;

use App\Jobs\RunPanelTask;
use App\Models\PanelTask;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The slow tasks of the panel (WordPress installs, updates, restore tests)
 * and the jobs the queue could not finish. A failed task was invisible before
 * this page.
 */
class SlowTasksController extends Controller
{
    public function index(): View
    {
        return view('admin.tasks.index', [
            'tasks' => PanelTask::latest()->limit(50)->get(),
            'jobs' => DB::table('failed_jobs')->orderByDesc('failed_at')->limit(50)->get(),
        ]);
    }

    public function retryTask(PanelTask $task): RedirectResponse
    {
        if ($task->status !== PanelTask::STATUS_FAILED) {
            return back()->with('error', 'Only a failed task can run again.');
        }

        $task->update([
            'status' => PanelTask::STATUS_QUEUED,
            'message' => null,
            'result' => null,
            'finished_at' => null,
        ]);

        RunPanelTask::dispatch($task->id);

        Audit::log('task.retry', 'Queued the task '.$task->id.' again');

        return back()->with('status', 'The task runs again. This page shows the new result.');
    }

    public function retryJob(int $id): RedirectResponse
    {
        $job = DB::table('failed_jobs')->where('id', $id)->first();

        if ($job === null) {
            return back()->with('error', 'The failed job is gone.');
        }

        // The queue command asks for the UUID of the job, not its number.
        $code = Artisan::call('queue:retry', ['id' => [(string) $job->uuid]]);

        if ($code !== 0) {
            return back()->with('error', 'The retry failed: '.trim(Artisan::output()));
        }

        Audit::log('task.retry_job', 'Tried the failed job '.$id.' again');

        return back()->with('status', 'The job '.$id.' is back in the queue.');
    }

    public function forgetJob(int $id): RedirectResponse
    {
        $job = DB::table('failed_jobs')->where('id', $id)->first();

        if ($job === null) {
            return back()->with('error', 'The failed job is gone.');
        }

        $code = Artisan::call('queue:forget', ['id' => (string) $job->uuid]);

        if ($code !== 0) {
            return back()->with('error', 'The job could not be removed: '.trim(Artisan::output()));
        }

        Audit::log('task.forget_job', 'Removed the failed job '.$id);

        return back()->with('status', 'The failed job '.$id.' is removed.');
    }

    public function clearJobs(): RedirectResponse
    {
        Artisan::call('queue:flush');

        Audit::log('task.clear_jobs', 'Removed every failed job');

        return back()->with('status', 'The failed jobs are removed.');
    }
}
