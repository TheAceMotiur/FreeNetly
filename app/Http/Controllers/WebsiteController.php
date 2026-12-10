<?php

namespace App\Http\Controllers;

use App\Enums\ResourceStatus;
use App\Enums\WebServerEngine;
use App\Http\Requests\WebsiteRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\AccountHome;
use App\Services\AccountLimits;
use App\Services\DnsZoneService;
use App\Services\HostExecutor;
use App\Services\SslInspector;
use App\Services\SslService;
use App\Services\StackManager;
use App\Services\WebhookDispatcher;
use App\Services\WebServerConfigGenerator;
use App\Services\WebsiteBackupService;
use App\Services\WebsiteLogReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WebsiteController extends Controller
{
    public function __construct(
        private readonly WebServerConfigGenerator $configGenerator,
        private readonly StackManager $stacks,
        private readonly HostExecutor $host,
        private readonly AccountLimits $limits,
        private readonly SslInspector $ssl,
        private readonly WebsiteLogReader $logs,
        private readonly WebsiteBackupService $backups,
        private readonly WebhookDispatcher $webhooks,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->currentUser($request);
        $phpVersions = $this->stacks->phpVersions();

        return Inertia::render('websites/Index', [
            'websites' => Website::query()
                ->with('user:id,name')
                ->visibleTo($user)
                ->orderBy('domain')
                ->get()
                ->map(fn (Website $website): array => $this->payload($website))
                ->values(),
            'phpVersions' => $phpVersions,
            'stack' => $this->stacks->payload(),
            'accounts' => $user->isAdmin()
                ? User::query()->orderBy('name')->get(['id', 'name', 'email', 'username'])
                    ->map(fn (User $account): array => [
                        'id' => $account->id,
                        'name' => $account->name,
                        'email' => $account->email,
                        'username' => $account->username,
                    ])->values()
                : [],
            'canAssign' => $user->isAdmin(),
            'limit' => $this->limits->row($user, 'websites'),
            'defaults' => [
                'port' => 80,
                'phpVersion' => $phpVersions[0] ?? (string) config('panel.php_versions.0'),
                'status' => ResourceStatus::Active->value,
            ],
        ]);
    }

    public function store(WebsiteRequest $request): RedirectResponse
    {
        $user = $this->currentUser($request);

        $this->limits->ensure(
            $user,
            'websites',
            'domain',
            'This account reached its website limit. Ask the administrator for more.',
        );

        $this->limits->ensureDisk($user, 'domain');

        $ownerId = $this->ownerId($request, $user);
        $owner = User::query()->find($ownerId) ?? $user;
        $attributes = $request->safe()->except(['ssl_enabled', 'force_https', 'gzip_enabled', 'user_id']);

        if (! filled($attributes['document_root'] ?? null)) {
            $attributes['document_root'] = app(AccountHome::class)->documentRoot($owner, (string) $attributes['domain']);
        }

        $website = Website::query()->create([
            ...$attributes,
            'user_id' => $ownerId,
            'engine' => WebServerEngine::Apache,
            'ssl_enabled' => $request->boolean('ssl_enabled'),
            'force_https' => $request->boolean('force_https'),
            'gzip_enabled' => $request->boolean('gzip_enabled'),
        ]);

        app(AccountHome::class)->ensureSite($website);

        ActivityLog::record(
            'website.created',
            $website->domain.' was created.',
            $website,
            [],
            $user->email,
        );

        $this->webhooks->dispatch($user, 'website.created', ['id' => $website->id, 'domain' => $website->domain]);

        return to_route('websites.show', $website)
            ->with('success', 'Website '.$website->domain.' was created on Apache.')
            ->with('error', $this->host->ensureCertificate($website));
    }

    public function show(Request $request, Website $website): Response
    {
        $this->authorizeWebsite($request, $website);

        return Inertia::render('websites/Show', [
            'website' => $this->payload($website),
            'engine' => $website->engine->value,
            'config' => $this->configGenerator->generate($website),
            'configPath' => $this->configGenerator->configPath($website),
            'restartCommand' => $website->engine->restartCommand(),
            'phpHandler' => $website->engine->phpHandler(),
            'ssl' => $this->ssl->status($website),
            'logs' => $this->logs->tail($website, 150),
            'backups' => $this->backups->forWebsite($website)
                ->map(fn ($backup): array => [
                    'id' => $backup->id,
                    'filename' => $backup->filename,
                    'size' => $backup->sizeLabel(),
                    'createdAt' => $backup->created_at?->format('M j, Y H:i'),
                ])->values(),
            'phpVersions' => $this->stacks->phpVersions(),
        ]);
    }

    public function update(WebsiteRequest $request, Website $website): RedirectResponse
    {
        $user = $this->currentUser($request);
        $this->authorizeWebsite($request, $website);

        $website->update([
            ...$request->safe()->except(['ssl_enabled', 'force_https', 'gzip_enabled', 'user_id']),
            'user_id' => $this->ownerId($request, $user, $website),
            'engine' => WebServerEngine::Apache,
            'ssl_enabled' => $request->boolean('ssl_enabled'),
            'force_https' => $request->boolean('force_https'),
            'gzip_enabled' => $request->boolean('gzip_enabled'),
        ]);

        ActivityLog::record(
            'website.updated',
            $website->domain.' was updated.',
            $website,
            [],
            $user->email,
        );

        return to_route('websites.show', $website)
            ->with('success', 'Website settings were saved.')
            ->with('error', $this->host->ensureCertificate($website));
    }

    public function destroy(Request $request, Website $website): RedirectResponse
    {
        $user = $this->currentUser($request);
        $this->authorizeWebsite($request, $website);

        $domain = $website->domain;
        $website->delete();
        $this->webhooks->dispatch($user, 'website.deleted', ['domain' => $domain]);

        ActivityLog::record(
            'website.deleted',
            $domain.' was deleted.',
            null,
            ['domain' => $domain],
            $user->email,
        );

        return to_route('websites.index')->with('success', 'Website '.$domain.' was removed.');
    }

    /**
     * Move a single site and its PHP runtime onto the installed stack.
     */
    /**
     * One action for many sites, so a host change does not take one click per
     * site.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate([
            'action' => ['required', 'string', 'in:publish,ssl,backup,suspend,activate'],
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
        ]);

        $sites = Website::query()
            ->visibleTo($user)
            ->whereIn('id', array_map('intval', (array) $data['ids']))
            ->get();

        if ($sites->isEmpty()) {
            return back()->with('error', 'Pick at least one site of your account.');
        }

        $done = 0;
        $failed = 0;

        foreach ($sites as $site) {
            try {
                match ((string) $data['action']) {
                    'publish' => app(DnsZoneService::class)->apply(app(DnsZoneService::class)->ensure($site)),
                    'ssl' => app(SslService::class)->renew($site),
                    'backup' => $this->backups->create($site, $user),
                    'suspend' => $site->update(['status' => ResourceStatus::Suspended]),
                    'activate' => $site->update(['status' => ResourceStatus::Active]),
                };
                $done++;
            } catch (\Throwable) {
                $failed++;
            }
        }

        ActivityLog::record(
            'website.bulk',
            $done.' site(s) got the action '.$data['action'].'.',
            null,
            ['action' => $data['action'], 'ids' => $sites->pluck('id')->all()],
            $user->email,
            $user->id,
        );

        return back()->with(
            $failed === 0 ? 'success' : 'error',
            $done.' site(s) got "'.$data['action'].'".'.($failed > 0 ? ' '.$failed.' did not.' : ''),
        );
    }

    public function convert(Request $request, Website $website): RedirectResponse
    {
        $user = $this->currentUser($request);
        $this->authorizeWebsite($request, $website);

        $previous = $website->engine->label();
        $website->update([
            'engine' => WebServerEngine::Apache,
            'php_version' => $this->stacks->phpVersions()[0] ?? $website->php_version,
        ]);

        ActivityLog::record(
            'website.converted',
            $website->domain.' moved from '.$previous.' to Apache.',
            $website,
            ['from' => $previous, 'to' => WebServerEngine::Apache->label()],
            $user->email,
        );

        return to_route('websites.index')->with(
            'success',
            $website->domain.' now runs on Apache with PHP '.$website->php_version.'.',
        );
    }

    /**
     * Change the PHP runtime of one site without touching the others.
     */
    public function updatePhp(Request $request, Website $website): RedirectResponse
    {
        $user = $this->currentUser($request);
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'php_version' => ['required', 'string', Rule::in($this->phpVersions())],
        ]);

        $previous = $website->php_version;
        $website->update(['php_version' => $data['php_version']]);

        ActivityLog::record(
            'website.php',
            $website->domain.' moved from PHP '.$previous.' to PHP '.$website->php_version.'.',
            $website,
            ['from' => $previous, 'to' => $website->php_version],
            $user->email,
            $user->id,
        );

        return back()->with(
            'success',
            $website->domain.' now runs PHP '.$website->php_version.'. Apply it with: '.$website->engine->restartCommand(),
        );
    }

    public function storeBackup(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        try {
            $backup = $this->backups->create($website, $this->currentUser($request));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Backup '.$backup->filename.' was written ('.$backup->sizeLabel().').');
    }

    public function downloadBackup(Request $request, Website $website, WebsiteBackup $backup): BinaryFileResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->authorizeBackup($website, $backup);

        $path = $this->backups->path($backup);
        abort_unless(is_file($path), 404, 'The archive file is not on this server.');

        return response()->download($path, $backup->filename);
    }

    public function restoreBackup(Request $request, Website $website, WebsiteBackup $backup): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->authorizeBackup($website, $backup);

        try {
            $files = $this->backups->restore($backup);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', $files.' file(s) of '.$website->domain.' were restored from '.$backup->filename.'.');
    }

    public function destroyBackup(Request $request, Website $website, WebsiteBackup $backup): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->authorizeBackup($website, $backup);

        $filename = $backup->filename;
        $this->backups->delete($backup);

        ActivityLog::record(
            'website.backup_deleted',
            'Backup '.$filename.' of '.$website->domain.' was deleted.',
            $website,
            [],
            $this->currentUser($request)->email,
        );

        return back()->with('success', 'Backup '.$filename.' was deleted.');
    }

    private function authorizeWebsite(Request $request, Website $website): void
    {
        abort_unless($website->isVisibleTo($this->currentUser($request)), 403);
    }

    private function authorizeBackup(Website $website, WebsiteBackup $backup): void
    {
        abort_unless($backup->website_id === $website->id, 404);
    }

    /**
     * @return array<int, string>
     */
    private function phpVersions(): array
    {
        $versions = $this->stacks->phpVersions();

        return $versions !== [] ? $versions : array_values((array) config('panel.php_versions'));
    }

    /**
     * Only an administrator may move a site to another account.
     */
    private function ownerId(WebsiteRequest $request, User $user, ?Website $website = null): int
    {
        $requested = $request->input('user_id');

        if ($user->isAdmin() && $requested !== null && $requested !== '') {
            return (int) $requested;
        }

        if ($website instanceof Website && $website->user_id !== null) {
            return $website->user_id;
        }

        return $user->id;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Website $website): array
    {
        return [
            'id' => $website->id,
            'domain' => $website->domain,
            'engine' => $website->engine->value,
            'engineLabel' => $website->engine->label(),
            'documentRoot' => $website->document_root,
            'phpVersion' => $website->php_version,
            'port' => $website->port,
            'sslEnabled' => $website->ssl_enabled,
            'forceHttps' => $website->force_https,
            'gzipEnabled' => $website->gzip_enabled,
            'status' => $website->status->value,
            'statusLabel' => $website->status->label(),
            'owner' => $website->owner,
            'userId' => $website->user_id,
            'accountName' => $website->user?->name,
            'notes' => $website->notes,
            'configPath' => $this->configGenerator->configPath($website),
            'createdAt' => $website->created_at?->format('M j, Y'),
        ];
    }
}
