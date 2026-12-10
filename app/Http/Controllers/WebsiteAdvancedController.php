<?php

namespace App\Http\Controllers;

use App\Models\BackupTarget;
use App\Models\SecurityScan;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\BackupManager;
use App\Services\Deliverability;
use App\Services\GitDeploy;
use App\Services\Hardening;
use App\Services\IpManager;
use App\Services\Monitor;
use App\Services\RuntimeManager;
use App\Services\Staging;
use App\Services\WebsiteFileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One page for the advanced tools of a site: runtime, security, git, staging,
 * mail DNS, addresses and backup targets.
 */
class WebsiteAdvancedController extends Controller
{
    public function __construct(
        private readonly RuntimeManager $runtime,
        private readonly Hardening $hardening,
        private readonly GitDeploy $git,
        private readonly Staging $staging,
        private readonly Deliverability $deliverability,
        private readonly IpManager $ips,
        private readonly BackupManager $backups,
        private readonly WebsiteFileService $files,
        private readonly Monitor $monitor,
    ) {}

    public function show(Request $request, Website $website): Response
    {
        $this->authorizeWebsite($request, $website);
        $user = $this->currentUser($request);
        $scan = SecurityScan::query()->where('website_id', $website->id)->latest('id')->first();

        return Inertia::render('websites/Advanced', [
            'website' => [
                'id' => $website->id,
                'domain' => $website->domain,
            ],
            'runtime' => $this->runtime->payload($website),
            'security' => [
                'waf' => $website->waf_enabled,
                'hotlink' => $website->hotlink_protection,
                'dirAuth' => $website->dir_auth,
                'scan' => $scan?->findings,
                'scanAt' => $scan?->created_at?->diffForHumans(),
            ],
            'git' => $this->git->payload($website),
            'staging' => $this->staging->payload($website),
            'deliverability' => $this->deliverability->report($website),
            'addresses' => $this->ips->payload($website),
            'backups' => [
                'targets' => $this->backups->payload($user),
                'rows' => WebsiteBackup::query()
                    ->where('website_id', $website->id)
                    ->latest('id')
                    ->limit(10)
                    ->get()
                    ->map(fn (WebsiteBackup $backup): array => [
                        'id' => $backup->id,
                        'filename' => $backup->filename,
                        'size' => $backup->sizeLabel(),
                        'at' => $backup->created_at?->diffForHumans(),
                    ])->values(),
            ],
            'trash' => $this->files->trashListing($website),
            'alerts' => $this->monitor->alerts($user)->map(fn ($alert): array => [
                'id' => $alert->id,
                'message' => $alert->message,
                'level' => $alert->level,
                'at' => $alert->created_at?->diffForHumans(),
                'read' => $alert->read_at !== null,
            ])->values(),
        ]);
    }

    public function php(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'php_version' => ['required', 'string', 'max:16'],
            'php_extensions' => ['array'],
            'php_extensions.*' => ['string', 'max:32'],
        ]);

        try {
            $task = $this->runtime->applyPhp($website, $this->currentUser($request), (string) $data['php_version'], (array) ($data['php_extensions'] ?? []));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'PHP '.$data['php_version'].' pool queued as host task #'.$task->id.'.');
    }

    public function app(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'runtime' => ['required', 'in:node,python'],
            'runtime_version' => ['required', 'string', 'max:16'],
            'app_port' => ['required', 'integer', 'between:1024,65535'],
            'app_root' => ['nullable', 'string', 'max:255'],
            'app_command' => ['nullable', 'string', 'max:500'],
            'env' => ['array'],
            'env.*' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $task = $this->runtime->applyApp($website, $this->currentUser($request), [
                'runtime' => $data['runtime'],
                'version' => $data['runtime_version'],
                'port' => (int) $data['app_port'],
                'root' => $data['app_root'] ?? null,
                'command' => $data['app_command'] ?? null,
                'env' => (array) ($data['env'] ?? []),
            ]);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', ucfirst($data['runtime']).' app queued as host task #'.$task->id.'.');
    }

    public function stop(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $task = $this->runtime->stop($website, $this->currentUser($request));

        return back()->with('success', 'App stop queued as host task #'.$task->id.'.');
    }

    public function security(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'waf' => ['boolean'],
            'hotlink' => ['boolean'],
            'auth_user' => ['nullable', 'string', 'max:40'],
            'auth_password' => ['nullable', 'string', 'min:8', 'max:72'],
        ]);

        $task = $this->hardening->apply($website, $this->currentUser($request), $data);

        return back()->with('success', 'Security rules saved and queued as host task #'.$task->id.'.');
    }

    public function scan(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $scan = $this->hardening->scan($website);
        $high = collect($scan->findings)->where('level', 'high')->count();

        return back()->with('success', 'Scan done. '.count($scan->findings).' finding(s), '.$high.' high.');
    }

    public function gitConnect(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'repo' => ['required', 'string', 'max:255'],
            'branch' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $task = $this->git->connect($website, $this->currentUser($request), $data);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Repository saved. Clone queued as host task #'.$task->id.'.');
    }

    public function gitBranch(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate(['branch' => ['required', 'string', 'max:64']]);

        try {
            $task = $this->git->switchBranch($website, $this->currentUser($request), (string) $data['branch']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Branch switch to '.$data['branch'].' is host task #'.$task->id.'.');
    }

    public function gitDeploy(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        try {
            $deployment = $this->git->deploy($website, $this->currentUser($request));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Deploy of '.$deployment->branch.' queued.');
    }

    public function gitRollback(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate(['commit' => ['required', 'string', 'max:40']]);

        try {
            $this->git->rollback($website, $this->currentUser($request), (string) $data['commit']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Rollback to '.$data['commit'].' queued.');
    }

    public function gitDisconnect(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->git->disconnect($website);

        return back()->with('success', 'The repository was removed from this site.');
    }

    public function stagingCreate(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        try {
            $staging = $this->staging->create($website, $this->currentUser($request));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Staging site '.$staging->domain.' was made.');
    }

    public function stagingPush(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        try {
            $task = $this->staging->push($website, $this->currentUser($request), ! $request->boolean('files_only'));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Push to live queued as host task #'.$task->id.'. A backup was taken first.');
    }

    /**
     * Show what a push would change before it runs.
     */
    public function stagingPreview(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        try {
            $lines = $this->staging->previewPush($website, ! $request->boolean('files_only'));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()
            ->with('info', 'Nothing was copied. '.count($lines).' line(s) show what a push would change.')
            ->with('dryRun', $lines);
    }

    public function stagingDestroy(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        if (! $website->isStaging()) {
            return back()->with('error', 'This site is not a staging copy.');
        }

        $domain = $website->domain;
        $this->staging->destroy($website);

        return to_route('websites.index')->with('success', 'Staging site '.$domain.' was removed from the panel.');
    }

    public function deliverability(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $report = $this->deliverability->report($website);

        return back()->with('success', 'Mail DNS score: '.$report['score'].' ('.$report['grade'].').');
    }

    public function fixDeliverability(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $data = $request->validate(['check' => ['required', 'string', 'max:20']]);

        try {
            $count = $this->deliverability->fix($website, (string) $data['check']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with($count > 0 ? 'success' : 'error', $count.' record(s) added. Publish the zone to use them.');
    }

    public function addresses(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'dedicated_ip' => ['nullable', 'string', 'max:45'],
            'ipv6' => ['nullable', 'string', 'max:45'],
        ]);

        try {
            $task = $this->ips->assign($website, $this->currentUser($request), $data);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Address change queued as host task #'.$task->id.'.');
    }

    public function targetStore(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'kind' => ['required', 'in:s3,rsync'],
            'bucket' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:40'],
            'host' => ['nullable', 'string', 'max:190'],
            'path' => ['nullable', 'string', 'max:190'],
        ]);

        $config = array_filter($data, fn ($value): bool => filled($value));
        unset($config['kind']);

        try {
            $this->backups->saveTarget($website, $this->currentUser($request), (string) $data['kind'], $config);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Backup target saved. New backups copy to it.');
    }

    public function targetDestroy(Request $request, Website $website, int $target): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        BackupTarget::query()->where('website_id', $website->id)->whereKey($target)->delete();

        return back()->with('success', 'Backup target removed.');
    }

    public function backupVerify(Request $request, Website $website, WebsiteBackup $backup): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        abort_unless($backup->website_id === $website->id, 404);

        $result = $this->backups->verify($backup);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function backupRestoreNew(Request $request, Website $website, WebsiteBackup $backup): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        abort_unless($backup->website_id === $website->id, 404);

        $data = $request->validate(['domain' => ['required', 'string', 'max:190']]);

        try {
            $site = $this->backups->restoreAsNew($backup, $this->currentUser($request), (string) $data['domain']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return to_route('websites.index')->with('success', 'Backup restored into the new site '.$site->domain.'.');
    }

    public function readAlerts(Request $request): RedirectResponse
    {
        $this->monitor->markRead($this->currentUser($request));

        return back()->with('success', 'Alerts marked as read.');
    }

    private function authorizeWebsite(Request $request, Website $website): void
    {
        abort_unless($website->isVisibleTo($this->currentUser($request)), 403);
    }
}
