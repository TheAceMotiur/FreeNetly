<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Models\CronJob;
use App\Models\DnsZone;
use App\Models\FtpAccount;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\ManagedDatabase;
use App\Models\ParkedDomain;
use App\Models\Subdomain;
use App\Models\User;
use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\Audit;
use App\Services\BackupService;
use App\Services\DnsZones;
use App\Services\DomainGuard;
use App\Services\ManagedDatabases;
use App\Services\OwnerAlerts;
use App\Services\PanelHelper;
use App\Services\PhpVersions;
use App\Services\SiteCheck;
use App\Services\SiteRules;
use App\Services\SiteSecurity;
use App\Services\SiteUser;
use App\Services\Staging;
use App\Services\Subdomains;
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

    public function store(Request $request, ApacheSites $sites, DnsZones $dns, DomainGuard $guard): RedirectResponse
    {
        $data = Validator::make($request->all(), [
            'domain' => ['required', 'string', 'max:253', 'regex:'.Website::DOMAIN_REGEX],
            'php_version' => ['required', 'string', 'in:'.implode(',', PhpVersions::available())],
        ])->validate();

        $domain = strtolower(trim($data['domain']));

        if ($problem = $guard->conflict($domain)) {
            return back()->withInput()->with('error', $problem);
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

    public function destroy(Request $request, Website $website, ApacheSites $sites, DnsZones $dns, BackupService $backups, Subdomains $subdomains): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        // The main site holds the domain of the hosting account. Without it the
        // account shows no website, so only the account itself can be removed.
        if ($website->user?->domain === $website->domain) {
            return back()->with('error', 'This is the main website of the account '.$website->domain
                .'. Terminate the account to remove it.');
        }

        // Other rows point at this site. A cascade delete would remove the
        // panel rows but leave mail folders, FTP logins and Apache aliases.
        $dependencies = [];

        if (Mailbox::where('website_id', $website->id)->exists()) {
            $dependencies[] = 'mailboxes';
        }
        if (MailAlias::where('website_id', $website->id)->exists()) {
            $dependencies[] = 'mail aliases';
        }
        if (ParkedDomain::where('website_id', $website->id)->exists()) {
            $dependencies[] = 'parked domains';
        }
        if (FtpAccount::where('website_id', $website->id)->exists()) {
            $dependencies[] = 'FTP accounts';
        }
        if (CronJob::where('website_id', $website->id)->exists()) {
            $dependencies[] = 'cron jobs';
        }

        if ($dependencies !== []) {
            return back()->with('error', 'Remove the '.implode(', ', $dependencies).' of '.$website->domain
                .' first. They belong to this site.');
        }

        $deleteFiles = $request->boolean('delete_files');
        $domain = $website->domain;
        $websiteId = $website->id;

        try {
            $subdomains->removeForWebsite($website);
            $sites->delete($domain, $deleteFiles);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Apache could not remove the website: '.$exception->getMessage());
        }

        $backups->deleteForWebsite($websiteId);
        $website->delete();

        $zoneNote = '';
        $zone = DnsZone::where('domain', $domain)->first();

        if ($zone !== null
            && ! Website::where('domain', $domain)->exists()
            && ! User::where('domain', $domain)->exists()
            && ! ParkedDomain::where('domain', $domain)->exists()) {
            try {
                $dns->destroy($zone);
                $zoneNote = ' The DNS zone is removed.';
            } catch (RuntimeException $exception) {
                report($exception);
                $zoneNote = ' The DNS zone could not be removed: '.$exception->getMessage();
            }
        }

        Audit::log('site.delete', 'Removed website '.$domain.($deleteFiles ? ' and deleted its files' : ' and archived its files'));

        $fileNote = $deleteFiles ? ' Its files are deleted.' : ' Its files are archived.';

        return redirect()->route('websites.index')
            ->with('status', "The website {$domain} is removed.{$fileNote}".$zoneNote);
    }

    public function secure(Request $request, Website $website, ApacheSites $sites): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $email = $this->acmeEmail($website->domain);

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

    /**
     * Move a site to a new name. The files are copied to the new site, the old
     * site is removed and the old files are archived. A backup comes first.
     */
    public function changeDomain(
        Request $request,
        Website $website,
        ApacheSites $sites,
        PanelHelper $helper,
        BackupService $backups,
        DomainGuard $guard,
        DnsZones $dns,
        SiteRules $rules,
    ): RedirectResponse {
        $this->authorizeSite($request, $website);

        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253', 'regex:'.Website::DOMAIN_REGEX],
        ]);

        $new = strtolower(trim($data['domain']));
        $old = $website->domain;

        if ($new === $old) {
            return back()->with('error', 'Use a different domain.');
        }

        if ($website->user?->domain === $old) {
            return back()->with('error', 'This is the main website of the account. The account domain cannot change here.');
        }

        if ($website->https || $website->force_https) {
            return back()->with('error', 'Turn HTTPS off for '.$old.' before you change the domain. Ask for a certificate on the new name after the change.');
        }

        if (Mailbox::where('website_id', $website->id)->exists() || ParkedDomain::where('website_id', $website->id)->exists()) {
            return back()->with('error', 'Remove the mailboxes and the parked domains of '.$old.' first. Mail stays on the old name.');
        }

        if (Subdomain::where('website_id', $website->id)->exists()) {
            return back()->with('error', 'Remove the subdomains of '.$old.' first. They use the old domain name.');
        }

        if ($website->staging_source_id !== null || Website::where('staging_source_id', $website->id)->exists()) {
            return back()->with('error', 'A staging copy is linked to '.$old.'. Remove the link first.');
        }

        if ($problem = $guard->conflict($new, $website)) {
            return back()->with('error', $problem);
        }

        try {
            $backup = $backups->createSite($website);
            $sites->create($new, (string) $website->php_version);
            $sites->configurePhp(
                $new,
                (string) $website->php_version,
                (int) $website->php_memory_mb,
                (int) $website->php_max_execution,
                (int) $website->php_upload_mb,
                (int) $website->php_max_children,
                $website->php_extensions,
            );
            $helper->run('site:clone', $old, $new);
            $sites->delete($old);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The domain change failed: '.$exception->getMessage());
        }

        $website->update([
            'domain' => $new,
            'document_root' => $sites->documentRoot($new),
            'system_user' => SiteUser::forDomain($new),
            'https' => false,
            'force_https' => false,
        ]);

        $note = '';

        try {
            $rules->apply($website->fresh());
        } catch (RuntimeException $exception) {
            report($exception);
            $note .= ' The site rules could not be applied to the new name.';
        }

        try {
            if ($dns->createIfMissing($new)->wasRecentlyCreated) {
                $note .= ' A DNS zone for the new name was created.';
            }
        } catch (RuntimeException $exception) {
            report($exception);
            $note .= ' The DNS zone could not be created.';
        }

        Audit::log('site.domain', 'Moved the website '.$old.' to '.$new.' (backup '.$backup->filename.')');

        return redirect()->route('websites.index')
            ->with('status', "The site {$old} now uses {$new}. A backup was saved first: {$backup->filename}."
                .' The old files are archived. Turn HTTPS on for the new name when the DNS record is ready.'.$note);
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

    /**
     * Scan the files of one site for malware and common web shells.
     */
    public function scan(Request $request, Website $website, SiteSecurity $security): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        try {
            $result = $security->scan($website);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The scan failed: '.$exception->getMessage());
        }

        Audit::log('site.scan', 'Scanned '.$website->domain.' for malware');

        if ($result['threats'] === []) {
            return redirect()->route('websites.index')
                ->with('status', 'The scan of '.$website->domain.' found no malware in '.$result['scanned'].' file(s).');
        }

        return redirect()->route('websites.index')
            ->with('error', 'The scan of '.$website->domain.' found '.count($result['threats']).' file(s) to check. See the list on the Websites page.');
    }

    /**
     * Switch the web attack filter of one site on or off.
     */
    public function waf(Request $request, Website $website, SiteSecurity $security): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $on = ! $website->waf_enabled;

        try {
            $security->waf($website, $on);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The web attack filter was not changed: '.$exception->getMessage());
        }

        Audit::log('site.waf', ($on ? 'Enabled' : 'Disabled').' the web attack filter for '.$website->domain);

        return redirect()->route('websites.index')->with('status', $on
            ? 'The web attack filter is on for '.$website->domain.'. Common SQL injection, cross-site scripting and path attacks are blocked.'
            : 'The web attack filter is off for '.$website->domain.'.');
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

    public function check(Request $request, Website $website, SiteCheck $check): View
    {
        $this->authorizeSite($request, $website);

        return view('websites.check', [
            'website' => $website,
            'rows' => $check->check($website),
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

    public function staging(Request $request, Website $website, ApacheSites $sites, PanelHelper $helper, ManagedDatabases $databases, DomainGuard $guard): RedirectResponse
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

        if ($problem = $guard->conflict($domain, $website)) {
            return back()->with('error', $problem);
        }

        $package = $request->user()->package;

        if ($package !== null && Website::where('user_id', $request->user()->id)->count() >= $package->maxWebsites()) {
            return back()->with('error', 'Your package allows '.$package->addon_domains.' addon domains. Remove one first.');
        }

        // Check the database before the copy starts, so a wrong id leaves nothing behind.
        $databaseId = (int) ($data['database_id'] ?? 0);
        $sourceDatabase = null;

        if ($databaseId > 0) {
            $sourceDatabase = ManagedDatabase::where('user_id', $website->user_id)->find($databaseId);

            if ($sourceDatabase === null) {
                return back()->withInput()->with('error', 'That database does not belong to this account.');
            }
        }

        try {
            $sites->create($domain, (string) $website->php_version);
            $sites->configurePhp(
                $domain,
                (string) $website->php_version,
                (int) $website->php_memory_mb,
                (int) $website->php_max_execution,
                (int) $website->php_upload_mb,
                (int) $website->php_max_children,
                $website->php_extensions,
            );
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Apache could not create the staging site: '.$exception->getMessage());
        }

        $copy = Website::create([
            'domain' => $domain,
            'document_root' => $sites->documentRoot($domain),
            'system_user' => SiteUser::forDomain($domain),
            'php_version' => $website->php_version,
            'php_memory_mb' => $website->php_memory_mb,
            'php_max_execution' => $website->php_max_execution,
            'php_upload_mb' => $website->php_upload_mb,
            'php_max_children' => $website->php_max_children,
            'php_extensions' => $website->php_extensions,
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

        if ($sourceDatabase !== null) {
            try {
                $copy->update(['source_database' => $sourceDatabase->name]);
                $newName = $this->stagingDatabaseName($sourceDatabase->name);
                $password = $databases->create($newName);
                $helper->run('db:copy', $sourceDatabase->name, $newName);

                ManagedDatabase::create([
                    'name' => $newName,
                    'username' => $databases->username($newName),
                    'user_id' => $website->user_id,
                ]);

                $copy->update(['staging_database' => $newName]);
                $note = ' The database '.$sourceDatabase->name.' is copied to the new database '.$newName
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
     * Remove a staging copy: the site, its files, its staging database and
     * its backups. The live site stays as it is.
     */
    public function removeStaging(Request $request, Website $website, Staging $staging): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        if ($website->staging_source_id === null) {
            return back()->with('error', 'This website is not a staging copy of another site.');
        }

        try {
            $problems = $staging->remove($website, $request->boolean('delete_files'));
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $message = 'The staging copy '.$website->domain.' is removed. The live site stays.';

        if ($problems !== []) {
            $message .= ' Some steps failed: '.implode(' ', $problems);
        }

        return redirect()->route('websites.index')->with('status', $message);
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

        if ($website->user !== null && ! $website->user->isAdmin()) {
            if ($problem = $backups->accountLimitError($website->user)) {
                return back()->with('error', $problem);
            }
        }

        try {
            $backup = $backups->createSite($website);
        } catch (RuntimeException $exception) {
            report($exception);

            if ($owner = $website->user) {
                OwnerAlerts::setEvent($owner, 'backup_failed', 'crit', 'The backup of '.$website->domain.' failed: '.$exception->getMessage());
            }

            return back()->with('error', 'The backup failed: '.$exception->getMessage());
        }

        if ($owner = $website->user) {
            OwnerAlerts::clearEvent($owner, 'backup_failed');
        }

        Audit::log('backup.create', 'Created backup of '.$website->domain.' ('.$backup->filename.')');

        return redirect()->route('backups.index')
            ->with('status', 'The backup of '.$website->domain.' is ready: '.$backup->filename);
    }

    /**
     * Let's Encrypt rejects reserved addresses such as admin@freenetly.local.
     * Use the site domain when the panel has no usable contact address.
     */
    private function acmeEmail(string $domain): string
    {
        $email = strtolower(trim((string) config('panel.acme_email')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            foreach (['.local', '.localhost', '.test', '.invalid', '.example'] as $suffix) {
                if (str_ends_with($email, $suffix)) {
                    return 'admin@'.$domain;
                }
            }

            return $email;
        }

        return 'admin@'.$domain;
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
