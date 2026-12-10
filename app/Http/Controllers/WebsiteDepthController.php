<?php

namespace App\Http\Controllers;

use App\Models\CronJob;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\AppLifecycle;
use App\Services\BackupManager;
use App\Services\CertificateInventory;
use App\Services\CronJobService;
use App\Services\DnsExtras;
use App\Services\DnsZoneService;
use App\Services\HostTaskService;
use App\Services\SeatManager;
use App\Services\WebsiteBackupService;
use App\Services\WebsiteFileService;
use App\Services\WordPressToolkit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The site actions that do not fit the advanced page: app lifecycle, wildcard
 * TLS, DNS extras, cron history, file owner, WordPress steps and seats.
 */
class WebsiteDepthController extends Controller
{
    public function __construct(
        private readonly AppLifecycle $apps,
        private readonly CertificateInventory $certificates,
        private readonly DnsZoneService $zones,
        private readonly DnsExtras $dns,
        private readonly CronJobService $cron,
        private readonly WebsiteFileService $files,
        private readonly WordPressToolkit $wordpress,
        private readonly BackupManager $backups,
        private readonly SeatManager $seats,
        private readonly HostTaskService $tasks,
    ) {}

    public function appInstall(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, fn () => 'Install queued as host task #'.$this->apps->install($website, $this->currentUser($request))->id.'.');
    }

    public function appBuild(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, fn () => 'Build queued as host task #'.$this->apps->build($website, $this->currentUser($request))->id.'.');
    }

    public function appRestart(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, fn () => 'Restart queued as host task #'.$this->apps->restart($website, $this->currentUser($request))->id.'.');
    }

    public function sslWildcard(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, fn () => 'Wildcard certificate queued as host task #'.$this->certificates->wildcard($website, $this->currentUser($request))->id.'. Publish the TXT record first.');
    }

    public function sslTransport(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, function () use ($request, $website): string {
            $data = $request->validate([
                'hsts' => ['boolean'],
                'ocsp' => ['boolean'],
            ]);

            $task = $this->certificates->transport(
                $website,
                $this->currentUser($request),
                (bool) ($data['hsts'] ?? false),
                (bool) ($data['ocsp'] ?? false),
            );

            return 'TLS settings queued as host task #'.$task->id.'.';
        });
    }

    public function dnsDnssec(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, fn () => 'DNSSEC queued as host task #'.$this->dns->enableDnssec($this->zones->ensure($website))->id.'.');
    }

    public function dnsSecondary(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, function () use ($request, $website): string {
            $data = $request->validate([
                'ips' => ['required', 'array', 'min:1'],
                'ips.*' => ['string', 'max:45'],
            ]);

            $task = $this->dns->addSecondary($this->zones->ensure($website), (array) $data['ips']);

            return 'Secondary DNS queued as host task #'.$task->id.'.';
        });
    }

    public function cronRun(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, function () use ($request, $website): string {
            $data = $request->validate([
                'job' => ['required', 'integer'],
                'exit_code' => ['nullable', 'integer', 'between:0,255'],
                'output' => ['nullable', 'string', 'max:8000'],
            ]);

            $job = CronJob::query()->where('website_id', $website->id)->whereKey((int) $data['job'])->firstOrFail();
            $run = $this->cron->record($job, $data['exit_code'] === null ? null : (int) $data['exit_code'], $data['output'] ?? null);

            return 'Run #'.$run->id.' was stored for '.$job->label.'.';
        });
    }

    public function trashPurge(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, function () use ($website): string {
            return $this->files->purgeTrash($website).' trash item(s) removed.';
        });
    }

    public function fileOwnership(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, fn () => 'Ownership fix queued as host task #'.$this->tasks->queue(
            $this->currentUser($request),
            'files',
            'Fix file ownership for '.$website->domain,
            $this->files->ownershipCommand($website),
            $website,
        )->id.'.');
    }

    public function wpInstall(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, function () use ($request, $website): string {
            $data = $request->validate([
                'title' => ['nullable', 'string', 'max:120'],
                'admin_user' => ['nullable', 'string', 'max:40'],
                'admin_email' => ['nullable', 'email', 'max:190'],
                'admin_password' => ['nullable', 'string', 'min:10', 'max:72'],
            ]);

            return 'WordPress install queued as host task #'.$this->wordpress->install($website, $this->currentUser($request), $data)->id.'.';
        });
    }

    public function wpVerify(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, fn () => 'Core check queued as host task #'.$this->wordpress->verifyCore($website, $this->currentUser($request))->id.'.');
    }

    public function wpUpdate(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, function () use ($request, $website): string {
            $backups = app(WebsiteBackupService::class);

            return 'Update queued as host task #'.$this->wordpress->updateWithRollback($website, $this->currentUser($request), $backups)->id.'. A backup was taken first.';
        });
    }

    public function wpRollback(Request $request, Website $website, WebsiteBackup $backup): RedirectResponse
    {
        return $this->run($request, $website, function () use ($request, $website, $backup): string {
            $backups = app(WebsiteBackupService::class);

            return 'Rollback queued as host task #'.$this->wordpress->rollback($website, $this->currentUser($request), $backup, $backups)->id.'.';
        });
    }

    public function seats(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, function () use ($request, $website): string {
            $data = $request->validate([
                'email' => ['required', 'email', 'max:190'],
                'role' => ['nullable', 'string', 'max:20'],
                'abilities' => ['array'],
                'abilities.*' => ['string', 'max:20'],
            ]);

            $member = $this->seats->invite(
                $website,
                $this->currentUser($request),
                (string) $data['email'],
                (string) ($data['role'] ?? 'developer'),
                (array) ($data['abilities'] ?? []),
            );

            return 'Seat added for '.$member->user?->email.'.';
        });
    }

    public function revokeSeat(Request $request, Website $website, int $member): RedirectResponse
    {
        return $this->run($request, $website, function () use ($request, $website, $member): string {
            $this->seats->revoke($website, $this->currentUser($request), $member);

            return 'Seat removed.';
        });
    }

    public function backupWithDatabase(Request $request, Website $website): RedirectResponse
    {
        return $this->run($request, $website, function () use ($request, $website): string {
            $result = $this->backups->createWithDatabase($website, $this->currentUser($request));

            return 'Backup #'.$result['backup']->id.' made.'
                .($result['task'] === null ? ' No database was linked.' : ' The dump is host task #'.$result['task']->id.'.');
        });
    }

    private function run(Request $request, Website $website, callable $action): RedirectResponse
    {
        abort_unless($website->isVisibleTo($this->currentUser($request)), 403);

        try {
            $message = (string) $action();
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', $message);
    }
}
