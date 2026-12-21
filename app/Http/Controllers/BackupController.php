<?php

namespace App\Http\Controllers;

use App\Jobs\RunPanelTask;
use App\Models\Backup;
use App\Models\BackupRemoteTarget;
use App\Models\BackupSchedule;
use App\Models\PanelTask;
use App\Models\Website;
use App\Services\Audit;
use App\Services\BackupService;
use App\Services\OwnerAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $admin = $request->routeIs('admin.backups.*');

        return view($admin ? 'admin.backups.index' : 'backups.index', [
            'backups' => Backup::with('website')
                ->when(! $user->isAdmin(), fn ($query) => $query->whereHas(
                    'website',
                    fn ($sites) => $sites->where('user_id', $user->id),
                ))
                ->latest()
                ->paginate(50)
                ->withQueryString(),
            'websites' => $admin
                ? collect()
                : Website::where('user_id', $user->id)->orderBy('domain')->get(),
            'backupDir' => (string) config('panel.backup_dir'),
            'schedule' => $admin ? BackupSchedule::current() : null,
            'remoteTarget' => $admin ? BackupRemoteTarget::current() : null,
            'tasks' => $admin
                ? PanelTask::where('type', 'restore-drill')->latest()->limit(3)->get()
                : collect(),
        ]);
    }

    /**
     * Save the plan for the full backups: how often, at what time, how long
     * the files stay.
     */
    public function schedule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'frequency' => ['required', 'in:hourly,daily,weekly'],
            'hour' => ['required', 'integer', 'between:0,23'],
            'minute' => ['required', 'integer', 'between:0,59'],
            'keep_days' => ['required', 'integer', 'between:0,365'],
        ]);

        $schedule = BackupSchedule::current();

        $schedule->update([
            'enabled' => $request->boolean('enabled'),
            'frequency' => $data['frequency'],
            'hour' => (int) $data['hour'],
            'minute' => (int) $data['minute'],
            'keep_days' => (int) $data['keep_days'],
        ]);

        Audit::log('backup.schedule', 'Saved the backup plan: '.$data['frequency']
            .' at '.str_pad((string) $data['hour'], 2, '0', STR_PAD_LEFT)
            .':'.str_pad((string) $data['minute'], 2, '0', STR_PAD_LEFT)
            .', files kept for '.$data['keep_days'].' days');

        return back()->with('status', 'The backup plan is saved. The next run is '
            .($schedule->fresh()?->nextRunAt()?->format('Y-m-d H:i') ?? 'turned off').'.');
    }

    /**
     * Queue a real restore test. It uses a temporary folder and a temporary
     * database, so the live sites do not change.
     */
    /**
     * Save the off-site target that rclone copies backups to.
     */
    public function remoteSave(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'driver' => ['required', 'in:s3,b2'],
            'bucket' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            'region' => ['nullable', 'string', 'max:80'],
            'endpoint' => ['nullable', 'url:http,https', 'max:190'],
            'access_key' => ['required', 'string', 'max:190'],
            'secret_key' => ['nullable', 'string', 'max:500'],
            'path' => ['required', 'string', 'max:190', 'regex:#^[A-Za-z0-9._/-]*$#'],
        ]);

        $target = BackupRemoteTarget::current();
        $secret = trim((string) ($data['secret_key'] ?? ''));

        if ($target === null && $secret === '') {
            return back()->withInput()->with('error', 'Enter the secret key of the storage account.');
        }

        $values = [
            'driver' => $data['driver'],
            'bucket' => $data['bucket'],
            'region' => $data['region'] ?? null,
            'endpoint' => $data['endpoint'] ?? null,
            'access_key' => $data['access_key'],
            'path' => trim($data['path'], '/') ?: 'freenetly/backups',
            'enabled' => $request->boolean('enabled'),
        ];

        if ($secret !== '') {
            $values['secret_key'] = $secret;
        }

        if ($target === null) {
            BackupRemoteTarget::create($values);
        } else {
            $target->update($values);
        }

        Audit::log('backup.remote', 'Saved the off-site backup target '.$data['bucket']);

        return back()->with('status', 'The off-site target is saved. The next off-site copy uses it.');
    }

    public function remoteDestroy(BackupRemoteTarget $target): RedirectResponse
    {
        $target->delete();
        Audit::log('backup.remote.delete', 'Removed the off-site backup target');

        return back()->with('status', 'The off-site target is removed.');
    }

    public function drill(): RedirectResponse
    {
        $task = PanelTask::create([
            'type' => 'restore-drill',
            'status' => PanelTask::STATUS_QUEUED,
            'payload' => [],
        ]);

        RunPanelTask::dispatch($task->id);

        Audit::log('backup.drill', 'Queued a restore test');

        return back()->with('status', 'The restore test is running. This page shows the result when it is done.');
    }

    public function store(Request $request, BackupService $backups): RedirectResponse
    {
        $user = $request->user();

        try {
            if ($user->isAdmin()) {
                $backup = $backups->createFull();
            } else {
                $data = $request->validate([
                    'website_id' => ['nullable', 'integer'],
                ]);

                $chosen = (int) ($data['website_id'] ?? 0);

                $website = $chosen > 0
                    ? Website::where('user_id', $user->id)->find($chosen)
                    : Website::where('user_id', $user->id)->orderBy('id')->first();

                if ($chosen > 0 && $website === null) {
                    return back()->with('error', 'That website does not belong to this account.');
                }

                if ($website === null) {
                    return back()->with('error', 'You have no website to back up yet.');
                }

                if ($problem = $backups->accountLimitError($user)) {
                    return back()->with('error', $problem);
                }

                $backup = $backups->createSite($website);
            }
        } catch (RuntimeException $exception) {
            report($exception);
            OwnerAlerts::setEvent($user, 'backup_failed', 'crit', 'The backup failed: '.$exception->getMessage());

            return back()->with('error', 'The backup failed: '.$exception->getMessage());
        }

        OwnerAlerts::clearEvent($user, 'backup_failed');

        Audit::log('backup.create', 'Created backup '.$backup->filename);

        return redirect()->route($this->indexRoute($request))->with('status', 'The backup is ready: '.$backup->filename);
    }

    public function download(Request $request, Backup $backup): BinaryFileResponse
    {
        $this->authorizeBackup($request, $backup);
        abort_unless(is_file($backup->path()), 404, 'The backup file is gone.');

        return response()->download($backup->path(), $backup->filename);
    }

    public function restore(Request $request, Backup $backup, BackupService $backups): RedirectResponse
    {
        $this->authorizeBackup($request, $backup);

        try {
            $backups->restore($backup);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The restore failed: '.$exception->getMessage());
        }

        Audit::log('backup.restore', 'Restored backup '.$backup->filename);

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'The backup '.$backup->filename.' is restored. Check the sites now.');
    }

    /**
     * Put the whole server back from a full backup: mail, DNS, Apache sites,
     * cron files and the panel database.
     */
    public function restoreServer(Request $request, Backup $backup, BackupService $backups): RedirectResponse
    {
        $this->authorizeBackup($request, $backup);

        try {
            $backups->restoreServer($backup);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The server restore failed: '.$exception->getMessage());
        }

        Audit::log('backup.restore_server', 'Restored the whole server from '.$backup->filename);

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'The whole server is back from '.$backup->filename.'. Mail, DNS, Apache sites, cron files and the panel database are included. Sign in again if the panel asks.');
    }

    public function preview(Request $request, Backup $backup, BackupService $backups): View
    {
        $this->authorizeBackup($request, $backup);

        $listing = null;
        $error = null;

        try {
            $listing = $backups->listing($backup);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }

        return view('admin.backups.preview', [
            'backup' => $backup,
            'listing' => $listing,
            'error' => $error,
        ]);
    }

    public function offsite(Request $request, Backup $backup, BackupService $backups): RedirectResponse
    {
        $this->authorizeBackup($request, $backup);

        try {
            $backups->copyOffsite($backup);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The off-site copy failed: '.$exception->getMessage());
        }

        Audit::log('backup.offsite', 'Copied '.$backup->filename.' off-site');

        return back()->with('status', 'The backup is copied off-site.');
    }

    public function restoreDatabase(Request $request, Backup $backup, BackupService $backups): RedirectResponse
    {
        $this->authorizeBackup($request, $backup);

        $data = $request->validate([
            'database' => ['required', 'string', 'max:25', 'regex:/^[a-z][a-z0-9_]{1,24}$/'],
        ]);

        try {
            $backups->restoreDatabase($backup, $data['database']);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The database restore failed: '.$exception->getMessage());
        }

        Audit::log('backup.restore_db', 'Restored the database '.$data['database'].' from '.$backup->filename);

        return back()->with('status', 'The database '.$data['database'].' is back from the backup.');
    }

    public function restorePath(Request $request, Backup $backup, BackupService $backups): RedirectResponse
    {
        $this->authorizeBackup($request, $backup);

        $data = $request->validate([
            'path' => ['required', 'string', 'max:400', 'regex:#^[a-z0-9][a-z0-9.-]*/[A-Za-z0-9._/+-]+$#'],
        ]);

        try {
            $backups->restorePath($backup, $data['path']);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The file restore failed: '.$exception->getMessage());
        }

        Audit::log('backup.restore_path', 'Restored '.$data['path'].' from '.$backup->filename);

        return back()->with('status', 'The path '.$data['path'].' is back from the backup.');
    }

    public function verify(Request $request, Backup $backup, BackupService $backups): RedirectResponse
    {
        $this->authorizeBackup($request, $backup);

        try {
            $result = $backups->verify($backup);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The check failed: '.$exception->getMessage());
        }

        Audit::log('backup.verify', 'Checked backup '.$backup->filename);

        return redirect()->route($this->indexRoute($request))->with(
            'status',
            'The backup is good: '.$result['files'].' files and '.$result['databases']
                .' database(s) with '.$result['tables'].' table(s) came out of the archive.',
        );
    }

    public function destroy(Request $request, Backup $backup, BackupService $backups): RedirectResponse
    {
        $this->authorizeBackup($request, $backup);

        try {
            $backups->delete($backup);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Could not delete the backup: '.$exception->getMessage());
        }

        Audit::log('backup.delete', 'Deleted backup '.$backup->filename);

        return redirect()->route($this->indexRoute($request))->with('status', 'The backup is deleted.');
    }

    private function indexRoute(Request $request): string
    {
        return $request->routeIs('admin.backups.*') || $request->user()?->isAdmin()
            ? 'admin.backups.index'
            : 'backups.index';
    }

    /**
     * A full backup belongs to the admin. An account sees only its own sites.
     */
    private function authorizeBackup(Request $request, Backup $backup): void
    {
        $user = $request->user();
        $owner = $backup->website?->user_id;

        abort_unless($user->isAdmin() || ($owner !== null && $owner === $user->id), 403);
    }
}
