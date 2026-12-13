<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Models\ManagedDatabase;
use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\Audit;
use App\Services\BackupService;
use App\Services\DnsZones;
use App\Services\ManagedDatabases;
use App\Services\PanelHelper;
use App\Services\PhpVersions;
use App\Services\SiteRules;
use App\Services\SiteUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class WebsiteController extends Controller
{
    public function index(ApacheSites $sites): View
    {
        $user = request()->user();
        $websites = Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->latest()
            ->get();

        foreach ($websites as $website) {
            $website->setAttribute('enabled', $sites->isEnabled($website->domain));
        }

        return view('websites.index', [
            'websites' => $websites,
            'databases' => ManagedDatabase::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))->orderBy('name')->get(),
            'phpVersions' => PhpVersions::available(),
        ]);
    }

    public function store(Request $request, ApacheSites $sites, DnsZones $dns): RedirectResponse
    {
        $data = Validator::make($request->all(), [
            'domain' => ['required', 'string', 'max:253', 'regex:'.Website::DOMAIN_REGEX],
            'php_version' => ['required', 'string', 'in:'.implode(',', PhpVersions::available())],
        ])->validate();

        $domain = strtolower(trim($data['domain']));

        if (Website::where('domain', $domain)->exists() || $sites->exists($domain)) {
            return back()->withInput()->with('error', "The website {$domain} already exists.");
        }

        $package = $request->user()->package;

        if ($package !== null && Website::where('user_id', $request->user()->id)->count() >= $package->maxWebsites()) {
            return back()->withInput()->with('error', 'Your package allows '.$package->addon_domains.' addon domains. Remove one first.');
        }

        try {
            $sites->create($domain, $data['php_version']);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'Apache could not create the website: '.$exception->getMessage());
        }

        Website::create([
            'domain' => $domain,
            'document_root' => $sites->documentRoot($domain),
            'system_user' => SiteUser::forDomain($domain),
            'php_version' => $data['php_version'],
            'https' => false,
            'user_id' => $request->user()->id,
        ]);

        $zoneNote = '';

        try {
            if ($dns->createIfMissing($domain)->wasRecentlyCreated) {
                $zoneNote = ' A DNS zone for the domain was created.';
            }
        } catch (RuntimeException $exception) {
            report($exception);
            $zoneNote = ' The DNS zone could not be created; add it on the DNS zones page.';
        }

        Audit::log('site.create', 'Created website '.$domain.' with PHP '.$data['php_version']);

        return redirect()->route('websites.index')
            ->with('status', "The website {$domain} is online. Upload files to ".$sites->documentRoot($domain).'.'.$zoneNote);
    }

    public function toggle(Request $request, Website $website, ApacheSites $sites): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        try {
            if ($sites->isEnabled($website->domain)) {
                $sites->disable($website->domain);
                $message = "The website {$website->domain} is disabled.";
            } else {
                $sites->enable($website->domain);
                $message = "The website {$website->domain} is enabled.";
            }
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Apache rejected the change: '.$exception->getMessage());
        }

        Audit::log('site.toggle', $message);

        return redirect()->route('websites.index')->with('status', $message);
    }

    public function destroy(Request $request, Website $website, ApacheSites $sites): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        // The main site holds the domain of the hosting account. Without it the
        // account shows no website, so only the account itself can be removed.
        if ($website->user?->domain === $website->domain) {
            return back()->with('error', 'This is the main website of the account '.$website->domain
                .'. Terminate the account to remove it.');
        }

        try {
            $sites->delete($website->domain);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Apache could not remove the website: '.$exception->getMessage());
        }

        $website->delete();

        Audit::log('site.delete', 'Removed website '.$website->domain);

        return redirect()->route('websites.index')
            ->with('status', "The website {$website->domain} is removed. Its files stay in ".$sites->documentRoot($website->domain).'.');
    }

    public function secure(Request $request, Website $website, ApacheSites $sites): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $email = (string) config('panel.acme_email');

        if ($email === '') {
            return back()->with('error', 'Set PANEL_ACME_EMAIL in the panel .env file first.');
        }

        $dnsWarning = $this->dnsWarning($website->domain);

        if ($dnsWarning !== null) {
            return back()->with('error', $dnsWarning);
        }

        try {
            $sites->secure($website->domain, $email);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The certificate request failed: '.$exception->getMessage());
        }

        $website->update(['https' => true]);

        Audit::log('site.https', 'Enabled HTTPS for '.$website->domain);

        return redirect()->route('websites.index')
            ->with('status', "HTTPS is on for {$website->domain}. The certificate renews automatically.");
    }

    /**
     * Send every HTTP visitor to HTTPS, or allow HTTP again.
     */
    public function httpsOnly(Request $request, Website $website, ApacheSites $sites): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $on = ! $website->force_https;

        if ($on && ! $website->https) {
            return back()->with('error', 'Turn HTTPS on before you send every visitor to HTTPS.');
        }

        try {
            $sites->forceHttps($website->domain, $on);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Could not change the HTTPS setting: '.$exception->getMessage());
        }

        $website->update(['force_https' => $on]);

        Audit::log('site.https-only', ($on ? 'Enabled' : 'Disabled').' HTTPS only for '.$website->domain);

        return redirect()->route('websites.index')
            ->with('status', $on
                ? "{$website->domain} now sends every visitor to HTTPS."
                : "{$website->domain} answers on HTTP and HTTPS again.");
    }

    public function changePhp(Request $request, Website $website, ApacheSites $sites): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $data = $request->validate([
            'php_version' => ['required', 'string', 'in:'.implode(',', PhpVersions::available())],
        ]);

        if ($data['php_version'] === $website->php_version) {
            return redirect()->route('websites.index');
        }

        try {
            $sites->changePhp($website->domain, $data['php_version']);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Could not change the PHP version: '.$exception->getMessage());
        }

        $website->update(['php_version' => $data['php_version']]);

        Audit::log('site.php', 'Changed PHP of '.$website->domain.' to '.$data['php_version']);

        return redirect()->route('websites.index')
            ->with('status', "{$website->domain} now uses PHP {$data['php_version']}.");
    }

    public function phpSettingsForm(Request $request, Website $website): View
    {
        $this->authorizeSite($request, $website);

        return view('websites.php', ['website' => $website]);
    }

    public function phpSettings(Request $request, Website $website, ApacheSites $sites): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $data = $request->validate([
            'php_memory_mb' => ['required', 'integer', 'min:64', 'max:2048'],
            'php_max_execution' => ['required', 'integer', 'min:30', 'max:900'],
            'php_upload_mb' => ['required', 'integer', 'min:1', 'max:512'],
            'php_max_children' => ['required', 'integer', 'min:1', 'max:32'],
        ]);

        try {
            $sites->changePhpSettings(
                $website->domain,
                (int) $data['php_memory_mb'],
                (int) $data['php_max_execution'],
                (int) $data['php_upload_mb'],
                (int) $data['php_max_children'],
            );
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'Could not save the PHP settings: '.$exception->getMessage());
        }

        $website->update($data);

        Audit::log('site.php-settings', 'Changed the PHP settings of '.$website->domain);

        return redirect()->route('websites.index')
            ->with('status', 'The PHP settings of '.$website->domain.' are saved.');
    }

    public function logs(Request $request, Website $website, ApacheSites $sites): View
    {
        $this->authorizeSite($request, $website);

        $type = $request->query('type') === 'error' ? 'error' : 'access';
        $content = '';
        $disk = '';
        $error = null;

        $traffic = 0;

        try {
            $content = $sites->logs($website->domain, $type);
            $disk = $sites->diskUsage($website->domain);
            $traffic = (int) app(PanelHelper::class)->run('site:bandwidth', $website->domain);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }

        return view('websites.logs', [
            'website' => $website,
            'type' => $type,
            'content' => $content,
            'disk' => $disk,
            'traffic' => $traffic,
            'error' => $error,
        ]);
    }

    public function toolsForm(Request $request, Website $website): View
    {
        $this->authorizeSite($request, $website);

        return view('websites.tools', [
            'website' => $website,
            'rules' => $website->rules()->orderBy('id')->get(),
            'redirectCodes' => SiteRules::REDIRECT_CODES,
            'errorCodes' => SiteRules::ERROR_CODES,
        ]);
    }

    public function toolsStore(Request $request, Website $website, SiteRules $rules): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $data = $request->validate([
            'kind' => ['required', 'in:redirect,deny,error'],
            'path' => ['nullable', 'string', 'max:190'],
            'target' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'integer'],
        ]);

        $kind = $data['kind'];
        $path = $kind === 'deny' ? (string) ($data['target'] ?? '') : (string) ($data['path'] ?? '/');
        $target = $kind === 'deny' ? '' : (string) ($data['target'] ?? '');
        $code = (int) ($data['code'] ?? 0);

        if ($kind === 'deny' && filter_var($path, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return back()->withInput()->withErrors(['target' => 'Use an IPv4 address like 203.0.113.10.']);
        }

        if ($kind === 'redirect' && ! in_array($code, SiteRules::REDIRECT_CODES, true)) {
            return back()->withInput()->withErrors(['code' => 'Pick a redirect code.']);
        }

        if ($kind === 'error' && ! in_array($code, SiteRules::ERROR_CODES, true)) {
            return back()->withInput()->withErrors(['code' => 'Pick an error code.']);
        }

        if ($kind !== 'deny' && ! str_starts_with($path, '/')) {
            return back()->withInput()->withErrors(['path' => 'The path must start with a slash, for example /old-page.']);
        }

        try {
            $rules->add($website, $kind, $path, $target, $code);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The rule could not be saved: '.$exception->getMessage());
        }

        Audit::log('site.rule', 'Added a '.$kind.' rule to '.$website->domain);

        return redirect()->route('websites.tools', $website)->with('status', 'The rule is saved.');
    }

    public function toolsDestroy(Request $request, Website $website, int $rule, SiteRules $rules): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $row = $website->rules()->findOrFail($rule);
        $row->delete();

        try {
            $rules->apply($website);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The rule is removed, but Apache refused the change: '.$exception->getMessage());
        }

        Audit::log('site.rule.delete', 'Removed a rule from '.$website->domain);

        return redirect()->route('websites.tools', $website)->with('status', 'The rule is removed.');
    }

    public function staging(Request $request, Website $website, ApacheSites $sites, PanelHelper $helper, ManagedDatabases $databases): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253', 'regex:'.Website::DOMAIN_REGEX],
            'database_id' => ['nullable', 'integer', 'exists:managed_databases,id'],
        ]);

        $domain = strtolower(trim($data['domain']));

        if ($domain === $website->domain) {
            return back()->with('error', 'Use a different domain for the staging copy.');
        }

        if (Website::where('domain', $domain)->exists() || $sites->exists($domain)) {
            return back()->with('error', "The website {$domain} already exists.");
        }

        $package = $request->user()->package;

        if ($package !== null && Website::where('user_id', $request->user()->id)->count() >= $package->maxWebsites()) {
            return back()->with('error', 'Your package allows '.$package->addon_domains.' addon domains. Remove one first.');
        }

        try {
            $sites->create($domain, (string) $website->php_version);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Apache could not create the staging site: '.$exception->getMessage());
        }

        $copy = Website::create([
            'domain' => $domain,
            'document_root' => $sites->documentRoot($domain),
            'system_user' => SiteUser::forDomain($domain),
            'php_version' => $website->php_version,
            'https' => false,
            'user_id' => $website->user_id,
            'staging_source_id' => $website->id,
        ]);

        try {
            $helper->run('site:clone', $website->domain, $domain);
        } catch (RuntimeException $exception) {
            report($exception);
            $sites->delete($domain);
            $copy->delete();

            return back()->with('error', 'The files could not be copied: '.$exception->getMessage());
        }

        $note = ' The files are copied. The database is not copied.';
        $databaseId = (int) ($data['database_id'] ?? 0);

        if ($databaseId > 0) {
            $source = ManagedDatabase::where('user_id', $website->user_id)->find($databaseId);

            if ($source === null) {
                return back()->with('error', 'That database does not belong to this account.');
            }

            try {
                $copy->update(['source_database' => $source->name]);
                $newName = $this->stagingDatabaseName($source->name);
                $password = $databases->create($newName);
                $helper->run('db:copy', $source->name, $newName);

                ManagedDatabase::create([
                    'name' => $newName,
                    'username' => $databases->username($newName),
                    'user_id' => $website->user_id,
                ]);

                $copy->update(['staging_database' => $newName]);
                $note = ' The database '.$source->name.' is copied to the new database '.$newName
                    .' with the user '.$databases->username($newName).' and the password '.$password
                    .'. Put these values in the config file of the staging site.';
            } catch (RuntimeException|\Throwable $exception) {
                report($exception);
                $note = ' The files are copied, but the database copy failed: '.$exception->getMessage();
            }
        }

        Audit::log('site.staging', 'Copied '.$website->domain.' to '.$domain);

        return redirect()->route('websites.index')
            ->with('status', "The staging copy {$domain} is ready.".$note);
    }

    /**
     * A database name for the staging copy: stg_ plus part of the source name.
     */
    private function stagingDatabaseName(string $source): string
    {
        $base = preg_replace('/[^a-z0-9_]/', '_', strtolower($source)) ?? 'site';

        return 'stg_'.substr($base, 0, 16).'_'.strtolower(Str::random(4));
    }

    /**
     * Copy the staging files back to the live site. A backup comes first.
     */
    public function push(Request $request, Website $website, BackupService $backups, PanelHelper $helper): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $source = $website->staging_source_id === null ? null : Website::find($website->staging_source_id);

        if ($source === null) {
            return back()->with('error', 'This website is not a staging copy of another site.');
        }

        $data = $request->validate(['database' => ['nullable', 'boolean']]);

        try {
            $backup = $backups->createSite($source);
            $helper->run('site:push', $source->domain, $website->domain);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The push failed: '.$exception->getMessage());
        }

        $note = '';
        $dump = null;

        if ($request->boolean('database') && $website->staging_database && $website->source_database) {
            try {
                $dump = $helper->run('db:dump', $website->source_database);
                $helper->run('db:copy', $website->staging_database, $website->source_database);
                $note = ' The live database '.$website->source_database.' now holds the staging data.';
            } catch (RuntimeException $exception) {
                report($exception);
                $note = ' The files are pushed, but the database was not copied: '.$exception->getMessage();
            }
        } elseif ($request->boolean('database')) {
            $note = ' The database was not copied, because this staging copy has no database.';
        }

        $source->update([
            'last_push_backup' => $backup->filename,
            'last_push_db_dump' => $dump,
            'last_push_at' => now(),
            'source_database' => $website->source_database,
        ]);

        Audit::log('site.push', 'Pushed '.$website->domain.' to '.$source->domain.' (backup '.$backup->filename.')');

        return redirect()->route('websites.index')
            ->with('status', "The files of {$website->domain} are now on {$source->domain}. A backup was saved first: {$backup->filename}.".$note);
    }

    /**
     * Undo the last push: put the saved files and the database dump back.
     */
    public function rollback(Request $request, Website $website, BackupService $backups, PanelHelper $helper): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        if ($website->last_push_at === null) {
            return back()->with('error', 'There is no push to undo on this site.');
        }

        try {
            if ($website->last_push_backup !== null) {
                $backup = Backup::where('filename', $website->last_push_backup)->first();

                if ($backup === null) {
                    throw new RuntimeException('The backup of the last push is gone.');
                }

                $backups->restore($backup);
            }

            if ($website->last_push_db_dump !== null && $website->source_database !== null) {
                $helper->run('db:restore', $website->last_push_db_dump, $website->source_database);
            }
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The rollback failed: '.$exception->getMessage());
        }

        $website->update([
            'last_push_at' => null,
            'last_push_backup' => null,
            'last_push_db_dump' => null,
        ]);

        Audit::log('site.rollback', 'Undid the last push to '.$website->domain);

        return redirect()->route('websites.index')
            ->with('status', 'The last push is undone. The files and the database are back as they were.');
    }

    public function backup(Request $request, Website $website, BackupService $backups): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        try {
            $backup = $backups->createSite($website);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The backup failed: '.$exception->getMessage());
        }

        Audit::log('backup.create', 'Created backup of '.$website->domain.' ('.$backup->filename.')');

        return redirect()->route('backups.index')
            ->with('status', 'The backup of '.$website->domain.' is ready: '.$backup->filename);
    }

    /**
     * Let's Encrypt reads the domain from public DNS. Stop early when the A
     * record points somewhere else. An empty answer is not an error, because
     * a local DNS server may still answer for the domain.
     */
    private function dnsWarning(string $domain): ?string
    {
        $expected = (string) config('panel.dns_ip');

        if ($expected === '') {
            return null;
        }

        $records = @dns_get_record($domain, DNS_A) ?: [];
        $addresses = array_values(array_filter(array_column($records, 'ip')));

        if ($addresses === [] || in_array($expected, $addresses, true)) {
            return null;
        }

        return 'The DNS record for '.$domain.' points to '.implode(', ', $addresses)
            .', not to '.$expected.'. Change the A record first, then try again.';
    }

    /**
     * An account may only work on its own sites.
     */
    private function authorizeSite(Request $request, Website $website): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);
    }
}
