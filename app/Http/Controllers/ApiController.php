<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Models\DnsRecord;
use App\Models\DnsZone;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\ManagedDatabase;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountLifecycle;
use App\Services\AccountUsage;
use App\Services\ApacheSites;
use App\Services\Audit;
use App\Services\BackupService;
use App\Services\DnsZones;
use App\Services\DomainGuard;
use App\Services\MailAccounts;
use App\Services\ManagedDatabases;
use App\Services\PhpVersions;
use App\Services\SiteUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

/**
 * Small JSON API for scripts and automation tools. A token belongs to one
 * user, and the data is limited to what that user may open in the panel.
 */
class ApiController extends Controller
{
    public function sites(Request $request): JsonResponse
    {
        $user = $request->user();

        $sites = Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get(['domain', 'php_version', 'https', 'created_at']);

        return response()->json(['data' => $sites]);
    }

    public function usage(Request $request, AccountUsage $usage): JsonResponse
    {
        return response()->json(['data' => $usage->summary($request->user())]);
    }

    public function mailboxes(Request $request): JsonResponse
    {
        $user = $request->user();

        $boxes = Mailbox::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('email')
            ->get(['email', 'quota_mb', 'active', 'created_at']);

        return response()->json(['data' => $boxes]);
    }

    /**
     * Make one website for the owner of the token.
     */
    public function createSite(Request $request, ApacheSites $sites, DnsZones $dns, DomainGuard $guard): JsonResponse
    {
        $user = $request->user();

        $data = Validator::make($request->all(), [
            'domain' => ['required', 'string', 'max:253', 'regex:'.Website::DOMAIN_REGEX],
            'php_version' => ['required', 'string', 'in:'.implode(',', PhpVersions::available())],
        ])->validate();

        $domain = strtolower(trim($data['domain']));
        $package = $user->package;

        if ($package !== null && Website::where('user_id', $user->id)->count() >= $package->maxWebsites()) {
            return response()->json(['message' => 'The package allows '.$package->addon_domains.' addon domains.'], 422);
        }

        if ($problem = $guard->conflict($domain)) {
            return response()->json(['message' => $problem], 422);
        }

        try {
            $sites->create($domain, $data['php_version']);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => 'Apache could not create the site: '.$exception->getMessage()], 422);
        }

        $website = Website::create([
            'domain' => $domain,
            'document_root' => $sites->documentRoot($domain),
            'system_user' => SiteUser::forDomain($domain),
            'php_version' => $data['php_version'],
            'https' => false,
            'user_id' => $user->id,
        ]);

        try {
            $dns->createIfMissing($domain);
        } catch (RuntimeException $exception) {
            report($exception);
        }

        Audit::log('api.site.create', 'Created website '.$domain.' with PHP '.$data['php_version']);

        return response()->json(['data' => [
            'domain' => $website->domain,
            'php_version' => $website->php_version,
            'document_root' => $website->document_root,
        ]], 201);
    }

    /**
     * Make one mailbox on a website of the owner of the token.
     */
    public function createMailbox(Request $request, MailAccounts $mail): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'local' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9]([a-z0-9._-]{0,30}[a-z0-9])?$/'],
            'password' => ['required', 'string', 'min:12', 'max:64', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
            'quota_mb' => ['required', 'integer', 'min:128', 'max:10240'],
        ]);

        $website = Website::where('user_id', $user->id)->find($data['website_id']);

        if ($website === null) {
            return response()->json(['message' => 'That website does not belong to this token.'], 403);
        }

        $package = $user->package;

        if ($package !== null && Mailbox::where('user_id', $user->id)->count() >= $package->mailboxes) {
            return response()->json(['message' => 'The package allows '.$package->mailboxes.' mailboxes.'], 422);
        }

        $email = $data['local'].'@'.$website->domain;

        if (Mailbox::where('email', $email)->exists() || MailAlias::where('alias', $email)->exists()) {
            return response()->json(['message' => 'The address '.$email.' is already used.'], 422);
        }

        try {
            $mailbox = $mail->create($user, $website, $data['local'], $data['password'], (int) $data['quota_mb']);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => 'The mailbox could not be created: '.$exception->getMessage()], 422);
        }

        Audit::log('api.mail.create', 'Created mailbox '.$mailbox->email);

        return response()->json(['data' => [
            'email' => $mailbox->email,
            'quota_mb' => $mailbox->quota_mb,
        ]], 201);
    }

    public function destroyMailbox(Request $request, Mailbox $mailbox, MailAccounts $mail): JsonResponse
    {
        $user = $request->user();

        if (! $user->isAdmin() && $mailbox->user_id !== $user->id) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $email = $mailbox->email;

        try {
            $mail->delete($mailbox);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => 'The mailbox could not be removed: '.$exception->getMessage()], 422);
        }

        Audit::log('api.mail.delete', 'Removed mailbox '.$email);

        return response()->json(['message' => 'The mailbox '.$email.' is removed.']);
    }

    public function zones(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $zones = DnsZone::withCount('records')->orderBy('domain')->get(['id', 'domain', 'ip', 'serial']);

        return response()->json(['data' => $zones]);
    }

    public function backup(Request $request, BackupService $backups): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        try {
            $backup = $backups->createFull();
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => 'The backup failed: '.$exception->getMessage()], 422);
        }

        return response()->json([
            'data' => [
                'filename' => $backup->filename,
                'size' => $backup->size,
                'created_at' => $backup->created_at,
            ],
        ], 201);
    }

    /**
     * List the backups. Only an admin token sees the backup files.
     */
    public function backups(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $backups = Backup::latest()->get(['id', 'filename', 'kind', 'size', 'offsite_at', 'verified_at', 'created_at']);

        return response()->json(['data' => $backups]);
    }

    public function backupOffsite(Request $request, Backup $backup, BackupService $backups): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        try {
            $backups->copyOffsite($backup);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => 'The off-site copy failed: '.$exception->getMessage()], 422);
        }

        Audit::log('api.backup.offsite', 'Copied '.$backup->filename.' off-site');

        return response()->json(['message' => 'The backup is copied off-site.']);
    }

    /**
     * List the DNS records of one zone that the token may manage.
     */
    public function zoneRecords(Request $request, DnsZone $zone): JsonResponse
    {
        $this->authorizeZone($request, $zone);

        $records = $zone->records()->get(['id', 'name', 'type', 'content', 'ttl', 'priority']);

        return response()->json(['data' => $records]);
    }

    public function createZoneRecord(Request $request, DnsZone $zone, DnsZones $dns): JsonResponse
    {
        $this->authorizeZone($request, $zone);
        $user = $request->user();

        $data = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:253', 'regex:'.DnsZones::NAME_REGEX],
            'type' => ['required', 'string', 'in:'.implode(',', DnsZones::TYPES)],
            'content' => ['required', 'string', 'max:255'],
            'ttl' => ['nullable', 'integer', 'min:60', 'max:86400'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ])->validate();

        $type = strtoupper($data['type']);
        $name = strtolower(trim($data['name']));

        if (! $user->isAdmin()) {
            if (! in_array($type, DnsZones::CUSTOMER_TYPES, true)) {
                return response()->json(['message' => 'This token cannot add a '.$type.' record.'], 403);
            }

            if (in_array($type, ['A', 'AAAA'], true) && in_array($name, ['ns1', 'ns2'], true)) {
                return response()->json(['message' => 'The nameserver addresses belong to the server admin.'], 403);
            }
        }

        $content = DnsZones::content($type, trim($data['content']));
        $records = $zone->records()->get();

        if ($conflict = DnsZones::conflict($records, $type, $name)) {
            return response()->json(['message' => $conflict], 422);
        }

        if ($zone->records()->where('name', $name)->where('type', $type)->where('content', $content)->exists()) {
            return response()->json(['message' => 'That record already exists.'], 422);
        }

        $record = $zone->records()->create([
            'name' => $name,
            'type' => $type,
            'content' => $content,
            'ttl' => (int) ($data['ttl'] ?? 3600),
            'priority' => in_array($type, ['MX', 'SRV'], true) ? (int) ($data['priority'] ?? 10) : null,
        ]);

        try {
            $dns->sync($zone);
        } catch (RuntimeException $exception) {
            report($exception);
            $record->delete();

            return response()->json(['message' => 'The record could not be saved: '.$exception->getMessage()], 422);
        }

        Audit::log('api.dns.record.create', 'Added '.$type.' '.$name.' to '.$zone->domain);

        $body = ['data' => $record->only(['id', 'name', 'type', 'content', 'ttl', 'priority'])];
        $warning = DnsZones::addressWarning($records, $type, $name, $content);

        if ($warning !== null) {
            $body['warning'] = $warning;
        }

        return response()->json($body, 201);
    }

    public function destroyZoneRecord(Request $request, DnsZone $zone, DnsRecord $record, DnsZones $dns): JsonResponse
    {
        $this->authorizeZone($request, $zone);

        if ($record->dns_zone_id !== $zone->id) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        if (! $request->user()->isAdmin() && ! DnsZones::customerMayChange($record)) {
            return response()->json(['message' => 'This record is managed by the server admin.'], 403);
        }

        $data = $record->only(['name', 'type', 'content', 'ttl', 'priority']);
        $record->delete();

        try {
            $dns->sync($zone);
        } catch (RuntimeException $exception) {
            report($exception);
            $zone->records()->create($data);

            return response()->json(['message' => 'The record could not be removed: '.$exception->getMessage()], 422);
        }

        Audit::log('api.dns.record.delete', 'Removed '.$data['type'].' '.$data['name'].' from '.$zone->domain);

        return response()->json(['message' => 'The record is removed.']);
    }

    /**
     * List the databases of the token owner.
     */
    public function databases(Request $request): JsonResponse
    {
        $user = $request->user();

        $databases = ManagedDatabase::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'created_at']);

        return response()->json(['data' => $databases]);
    }

    public function createDatabase(Request $request, ManagedDatabases $manager): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:24', 'regex:/^[a-z][a-z0-9_]{1,24}$/'],
        ]);

        $name = $data['name'];
        $package = $user->package;

        if ($package !== null && ManagedDatabase::where('user_id', $user->id)->count() >= $package->mysql_databases) {
            return response()->json(['message' => 'The package allows '.$package->mysql_databases.' MySQL databases.'], 422);
        }

        if (ManagedDatabase::where('name', $name)->exists()) {
            return response()->json(['message' => 'The database '.$name.' already exists.'], 422);
        }

        try {
            $password = $manager->create($name);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'The database could not be created.'], 422);
        }

        $database = ManagedDatabase::create([
            'name' => $name,
            'username' => $manager->username($name),
            'user_id' => $user->id,
        ]);

        Audit::log('api.database.create', 'Created database '.$name);

        return response()->json(['data' => [
            'name' => $database->name,
            'username' => $database->username,
            'host' => (string) DB::connection(config('panel.database_connection'))->getConfig('host'),
            'password' => $password,
        ]], 201);
    }

    public function destroyDatabase(Request $request, ManagedDatabase $database, ManagedDatabases $manager, BackupService $backups): JsonResponse
    {
        $user = $request->user();

        if (! $user->isAdmin() && $database->user_id !== $user->id) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $remoteHosts = $database->remoteHosts()->pluck('host')->all();

        try {
            foreach ($remoteHosts as $host) {
                $manager->dropRemoteHost($database->name, $host);
            }
            $manager->drop($database->name, $database->username);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'The database could not be dropped.'], 422);
        }

        $name = $database->name;
        $ownerId = $database->user_id;

        foreach ($database->backups()->get() as $backup) {
            $backups->deleteDatabaseBackup($backup);
        }

        $database->remoteHosts()->delete();
        $database->delete();

        try {
            $manager->dropPhpMyAdminCredentials($ownerId);
        } catch (Throwable $exception) {
            report($exception);
        }

        Audit::log('api.database.delete', 'Dropped database '.$name);

        return response()->json(['message' => 'The database '.$name.' is dropped.']);
    }

    /**
     * List the hosting accounts. Only an admin token may use this.
     */
    public function accounts(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $accounts = User::with('package:id,name')
            ->whereNotNull('domain')
            ->orderBy('domain')
            ->get(['id', 'domain', 'email', 'name', 'package_id', 'reseller_id', 'is_reseller', 'suspended_at']);

        return response()->json(['data' => $accounts]);
    }

    public function suspendAccount(Request $request, User $account, AccountLifecycle $lifecycle): JsonResponse
    {
        $this->authorizeAccount($request, $account);

        try {
            $lifecycle->suspend($account);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'The account could not be suspended: '.$exception->getMessage()], 422);
        }

        Audit::log('api.account.suspend', 'Suspended account '.$account->domain);

        return response()->json(['message' => 'The account '.$account->domain.' is suspended.']);
    }

    public function resumeAccount(Request $request, User $account, AccountLifecycle $lifecycle): JsonResponse
    {
        $this->authorizeAccount($request, $account);

        try {
            $lifecycle->resume($account);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'The account could not be resumed: '.$exception->getMessage()], 422);
        }

        Audit::log('api.account.resume', 'Resumed account '.$account->domain);

        return response()->json(['message' => 'The account '.$account->domain.' is active again.']);
    }

    private function authorizeZone(Request $request, DnsZone $zone): void
    {
        $user = $request->user();

        if ($user->isAdmin() || $zone->isOwnedBy($user)) {
            return;
        }

        abort(404);
    }

    private function authorizeAccount(Request $request, User $account): void
    {
        abort_unless($request->user()->isAdmin(), 403);
        abort_unless($account->domain !== null && ! $account->isAdmin(), 404);
        abort_if($request->user()->is($account), 403);
    }
}
