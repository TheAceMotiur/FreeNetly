<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AppInstall;
use App\Models\CronJob;
use App\Models\DnsRecord;
use App\Models\HostTask;
use App\Models\SslCertificate;
use App\Models\Website;
use App\Services\CertificateInspector;
use App\Services\CronJobService;
use App\Services\DnsExtras;
use App\Services\DnsZoneService;
use App\Services\MailProvisioner;
use App\Services\PhpSiteSettings;
use App\Services\SitePreview;
use App\Services\SslService;
use App\Services\TrafficStats;
use App\Services\Uptime;
use App\Services\UsageCollector;
use App\Services\WebsiteFileService;
use App\Services\WordPressToolkit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One page per website with DNS, certificates, files, apps, cron and usage.
 */
class WebsiteToolsController extends Controller
{
    public function __construct(
        private readonly DnsZoneService $dns,
        private readonly DnsExtras $dnsExtras,
        private readonly SslService $ssl,
        private readonly WebsiteFileService $files,
        private readonly UsageCollector $usage,
        private readonly CronJobService $cronJobs,
        private readonly SitePreview $preview,
        private readonly TrafficStats $traffic,
        private readonly Uptime $uptime,
    ) {}

    public function show(Request $request, Website $website): Response|RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        try {
            $listing = $this->files->listing($website, (string) $request->query('path', ''));
        } catch (ValidationException $exception) {
            return to_route('websites.tools', $website)->with('error', $exception->validator->errors()->first());
        }

        $selected = null;

        if ($request->filled('file')) {
            try {
                $filePath = (string) $request->query('file');
                $selected = ['path' => $filePath, 'content' => $this->files->read($website, $filePath)];
            } catch (ValidationException) {
                $selected = null;
            }
        }

        $zone = $this->dns->ensure($website);
        $certificate = SslCertificate::query()->where('website_id', $website->id)->first();

        return Inertia::render('websites/Tools', [
            'website' => [
                'id' => $website->id,
                'domain' => $website->domain,
                'documentRoot' => $website->document_root,
                'rootPath' => $this->files->root($website),
                'sslEnabled' => $website->ssl_enabled,
            ],
            'dns' => [
                'domain' => $zone->domain,
                'nameservers' => [$zone->nameserver1, $zone->nameserver2],
                'records' => $zone->records->map(fn (DnsRecord $record): array => [
                    'id' => $record->id,
                    'name' => $record->name,
                    'type' => $record->type,
                    'content' => $record->content,
                    'ttl' => $record->ttl,
                    'priority' => $record->priority,
                ])->values(),
                'zonePath' => $this->dns->path($zone),
            ],
            'dnsTypes' => DnsRecord::TYPES,
            'dnssec' => $zone->dnssec,
            'dnsExtras' => $this->dnsExtras->payload($zone),
            'domains' => [
                'parent' => $website->parent?->domain,
                'children' => Website::query()
                    ->where('parent_id', $website->id)
                    ->orderBy('domain')
                    ->get()
                    ->map(fn (Website $child): array => [
                        'id' => $child->id,
                        'domain' => $child->domain,
                    ])->values(),
            ],
            'backup' => [
                'frequency' => $website->backup_frequency,
                'keep' => $website->backup_keep,
                'target' => $website->backup_target,
                'mail' => (bool) $website->backup_mail,
                'database' => (bool) $website->backup_database,
            ],
            'phpSettings' => $website->php_settings ?? [],
            'hasWordPress' => app(WordPressToolkit::class)->installed($website),
            'ssl' => $certificate === null ? null : [
                'status' => $certificate->status,
                'issuer' => $certificate->issuer,
                'expiresAt' => $certificate->expires_at?->format('M j, Y'),
                'daysLeft' => $certificate->daysLeft(),
                'lastError' => $certificate->last_error,
                'certPath' => $certificate->cert_path,
                'issuedAt' => $certificate->issued_at?->format('M j, Y H:i'),
            ],
            'files' => $listing,
            'selectedFile' => $selected,
            'apps' => AppInstall::query()
                ->where('website_id', $website->id)
                ->with('database:id,name')
                ->latest('id')
                ->get()
                ->map(fn (AppInstall $install): array => [
                    'id' => $install->id,
                    'app' => $install->app,
                    'version' => $install->version,
                    'status' => $install->status,
                    'adminUrl' => $install->admin_url,
                    'database' => $install->database?->name,
                    'createdAt' => $install->created_at?->format('M j, Y'),
                ])->values(),
            'appTypes' => collect(config('panel.apps', []))
                ->map(fn (array $app, string $key): array => ['key' => $key, 'label' => $app['label'] ?? $key])
                ->values(),
            'cron' => CronJob::query()
                ->where('website_id', $website->id)
                ->orderBy('id')
                ->get()
                ->map(fn (CronJob $job): array => [
                    'id' => $job->id,
                    'label' => $job->label,
                    'schedule' => $job->schedule,
                    'command' => $job->command,
                    'enabled' => $job->enabled,
                    'lastRunAt' => $job->last_run_at?->format('M j, Y H:i'),
                    'runs' => $this->cronJobs->history($job, 5),
                ])->values(),
            'traffic' => $this->traffic->forWebsite($website),
            'preview' => [
                'url' => $this->preview->url($website),
                'supported' => $this->preview->supports($website),
                'host' => $this->preview->host(),
            ],
            'uptime' => $this->uptime->summary($website),
            'usage' => $this->usage->history($website->user ?? $this->currentUser($request)),
            'hostTasks' => HostTask::query()
                ->where('website_id', $website->id)
                ->latest('id')
                ->take(10)
                ->get()
                ->map(fn (HostTask $task): array => [
                    'id' => $task->id,
                    'kind' => $task->kind,
                    'label' => $task->label,
                    'status' => $task->status,
                    'output' => $task->output,
                    'ranAt' => $task->ran_at?->format('M j, Y H:i'),
                ])->values(),
            'canApplyToHost' => (bool) config('panel.installer.apply_to_host'),
        ]);
    }

    /**
     * Turn the preview address on or off. The link works before the DNS of the
     * site points at this server.
     */
    public function previewToggle(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $actor = $this->currentUser($request);
        $on = $request->boolean('enabled', true);

        try {
            if ($on) {
                $task = $this->preview->enable($website, $actor);
                $this->log($request, 'website.preview_on', 'A preview link was made for '.$website->domain.'.', $website);

                return back()->with('success', 'Preview link ready as host task #'.$task->id.'. Open it once the host runs the task.');
            }

            $task = $this->preview->disable($website, $actor);
            $this->log($request, 'website.preview_off', 'The preview link of '.$website->domain.' was removed.', $website);

            return back()->with('success', $task === null ? 'This site had no preview link.' : 'Preview link removed as host task #'.$task->id.'.');
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }
    }

    /**
     * Check one site now, so the owner does not wait for the next run.
     */
    public function checkUptime(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $check = $this->uptime->check($website);

        return back()->with(
            $check->ok ? 'success' : 'error',
            $check->ok
                ? $website->domain.' answered in '.$check->response_ms.' ms.'
                : $website->domain.' did not answer: '.($check->error ?? 'no answer').'.',
        );
    }

    public function storeRecord(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate($this->recordRules());
        $zone = $this->dns->ensure($website);
        $record = $this->dns->record($zone, $data);

        $this->log($request, 'dns.record_created', $record->type.' record '.$record->name.' was added for '.$website->domain.'.', $website);

        return back()->with('success', 'Record added. Publish the zone to write it on the host.');
    }

    public function updateRecord(Request $request, Website $website, DnsRecord $record): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $zone = $this->dns->ensure($website);
        abort_unless($record->dns_zone_id === $zone->id, 404);

        $data = $request->validate($this->recordRules());

        $record->update([
            'name' => trim((string) $data['name']) ?: '@',
            'type' => strtoupper((string) $data['type']),
            'content' => trim((string) $data['content']),
            'ttl' => (int) ($data['ttl'] ?? 3600),
            'priority' => isset($data['priority']) && $data['priority'] !== '' ? (int) $data['priority'] : null,
        ]);

        $this->log($request, 'dns.record_updated', 'A DNS record of '.$website->domain.' was changed.', $website);

        return back()->with('success', 'Record saved. Publish the zone to write it on the host.');
    }

    public function destroyRecord(Request $request, Website $website, DnsRecord $record): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $zone = $this->dns->ensure($website);
        abort_unless($record->dns_zone_id === $zone->id, 404);

        $label = $record->type.' '.$record->name;
        $record->delete();

        $this->log($request, 'dns.record_deleted', $label.' was removed from '.$website->domain.'.', $website);

        return back()->with('success', 'Record removed. Publish the zone to write it on the host.');
    }

    public function publish(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $task = $this->dns->apply($this->dns->ensure($website));

        $this->log($request, 'dns.published', 'The DNS zone of '.$website->domain.' was written.', $website);

        return back()->with('success', 'Zone file written. Host task #'.$task->id.' will copy it to BIND and reload when a root host runs the worker.');
    }

    public function dkim(Request $request, Website $website, MailProvisioner $mail): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $zone = $this->dns->ensure($website);
        $value = $mail->dkim($zone);

        if ($value === null) {
            return back()->with('error', 'The DKIM key could not be made. Check the OpenSSL extension on the server.');
        }

        $this->log($request, 'dns.dkim', 'A DKIM key was made for '.$website->domain.'.', $website);

        return back()->with('success', 'DKIM key made. The TXT record default._domainkey was added. Publish the zone to use it.');
    }

    public function requestCertificate(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $certificate = $this->ssl->request($website);

        $this->log($request, 'ssl.requested', 'A certificate was requested for '.$website->domain.'.', $website);

        return back()->with('success', 'Certificate request for '.$website->domain.' is '.$certificate->status.'. The certbot task is queued for the host.');
    }

    public function updateBackups(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'backup_frequency' => ['required', Rule::in(['off', 'daily', 'weekly'])],
            'backup_keep' => ['required', 'integer', 'between:1,100'],
            'backup_target' => ['nullable', 'string', 'max:255'],
            'backup_mail' => ['boolean'],
            'backup_database' => ['boolean'],
        ]);

        $website->update([
            'backup_frequency' => (string) $data['backup_frequency'],
            'backup_keep' => (int) $data['backup_keep'],
            'backup_target' => filled($data['backup_target'] ?? null) ? (string) $data['backup_target'] : null,
            'backup_mail' => $request->boolean('backup_mail'),
            'backup_database' => $request->boolean('backup_database'),
        ]);

        $this->log($request, 'backup.schedule', 'The backup schedule of '.$website->domain.' was set to '.$data['backup_frequency'].'.', $website);

        return back()->with('success', 'Backup schedule saved. php artisan panel:backups runs it.');
    }

    public function updatePhpSettings(Request $request, Website $website, PhpSiteSettings $settings): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'php_settings' => ['array'],
            'php_settings.*' => ['nullable', 'string', 'max:32'],
        ]);

        try {
            $path = $settings->save($website, (array) ($data['php_settings'] ?? []));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->log($request, 'php.settings', 'The PHP settings of '.$website->domain.' were saved.', $website);

        return back()->with('success', 'PHP settings written to '.$path.'.');
    }

    public function importZone(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate(['zone' => ['required', 'string', 'max:20000']]);
        $zone = $this->dns->ensure($website);
        $count = $this->dns->import($zone, (string) $data['zone']);

        $this->log($request, 'dns.imported', $count.' record(s) were imported into '.$website->domain.'.', $website);

        return back()->with($count > 0 ? 'success' : 'error', $count.' record(s) imported. Publish the zone to write it on the host.');
    }

    public function enableDnssec(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $task = $this->dns->sign($this->dns->ensure($website));
        $this->log($request, 'dns.dnssec', 'DNSSEC signing was queued for '.$website->domain.'.', $website);

        return back()->with('success', 'DNSSEC signing queued as host task #'.$task->id.'.');
    }

    public function wordpress(Request $request, Website $website, WordPressToolkit $toolkit): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate(['action' => ['required', Rule::in(['core', 'plugins'])]]);
        $actor = $this->currentUser($request);

        $task = $data['action'] === 'core'
            ? $toolkit->updateCore($website, $actor)
            : $toolkit->updatePlugins($website, $actor);

        $this->log($request, 'wordpress.update', 'A WordPress update was queued for '.$website->domain.'.', $website);

        return back()->with('success', 'WordPress update queued as host task #'.$task->id.'.');
    }

    public function syncCertificate(Request $request, Website $website, CertificateInspector $inspector): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $certificate = $inspector->sync($website);

        $this->log($request, 'ssl.synced', 'The certificate file of '.$website->domain.' was read.', $website);

        return back()->with(
            $certificate?->status === 'issued' ? 'success' : 'error',
            $certificate?->status === 'issued'
                ? 'Certificate read. It is valid until '.($certificate->expires_at?->format('M j, Y') ?? 'an unknown date').'.'
                : 'No certificate file is readable yet. Run the certbot task on the host first.',
        );
    }

    public function renewCertificate(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $this->ssl->renew($website);

        $this->log($request, 'ssl.renewed', 'A certificate renewal was queued for '.$website->domain.'.', $website);

        return back()->with('success', 'Certificate renewal for '.$website->domain.' is queued for the host.');
    }

    /**
     * @return array<string, mixed>
     */
    private function recordRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:253', 'regex:/^(@|\*|[A-Za-z0-9_][A-Za-z0-9._-]*)$/'],
            'type' => ['required', 'string', Rule::in(DnsRecord::TYPES)],
            'content' => ['required', 'string', 'max:2000'],
            'ttl' => ['nullable', 'integer', 'min:60', 'max:86400'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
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
