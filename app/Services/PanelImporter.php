<?php

namespace App\Services;

use App\Enums\DatabaseEngine;
use App\Enums\ResourceStatus;
use App\Enums\WebServerEngine;
use App\Models\CronJob;
use App\Models\DatabaseInstance;
use App\Models\MailAccount;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PharData;
use Throwable;

/**
 * Reads a cPanel or DirectAdmin backup archive and makes the accounts, sites
 * and mailboxes it can find. Files come over for a single-domain archive.
 *
 * This is a best-effort import: databases and cron jobs are not restored here.
 */
class PanelImporter
{
    public function __construct(
        private readonly AccountLimits $limits,
        private readonly DnsZoneService $dns,
        private readonly HostTaskService $tasks,
    ) {}

    /**
     * @return array{panel: string, domains: array<int, string>, websites: int, mailboxes: int, databases: int, crons: int, dns_records: int, ssl_files: int, note: string}
     */
    public function import(string $archivePath, User $owner): array
    {
        $directory = storage_path('app/private/imports/'.Str::random(12));

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        try {
            (new PharData($archivePath))->extractTo($directory);
        } catch (Throwable) {
            throw ValidationException::withMessages(['archive' => 'The archive could not be opened. Use a tar.gz backup file.']);
        }

        $panel = is_dir($directory.'/homedir') || is_dir($directory.'/cp') ? 'cpanel' : 'directadmin';
        $domains = $this->domains($directory, $panel);
        $websites = 0;
        $mailboxes = 0;
        $crons = 0;
        $dnsRecords = 0;
        $newPasswords = [];

        foreach (array_slice($domains, 0, 10) as $domain) {
            if (Website::query()->where('domain', $domain)->exists()) {
                continue;
            }

            $website = Website::query()->create([
                'user_id' => $owner->id,
                'domain' => $domain,
                'engine' => WebServerEngine::Apache,
                'document_root' => '/var/www/'.$domain.'/public_html',
                'php_version' => (string) config('panel.php_versions.0', '8.4'),
                'port' => 80,
                'ssl_enabled' => true,
                'force_https' => true,
                'gzip_enabled' => true,
                'autossl' => true,
                'status' => ResourceStatus::Active,
                'owner' => $owner->name,
            ]);

            $this->dns->ensure($website);
            $websites++;

            foreach ($this->mailboxes($directory, $domain, $panel) as $email) {
                if (MailAccount::query()->where('email', $email)->exists()) {
                    continue;
                }

                $password = Str::password(18, symbols: true);

                MailAccount::query()->create([
                    'user_id' => $owner->id,
                    'email' => $email,
                    'domain' => $domain,
                    'quota_mb' => 1024,
                    'password' => $password,
                    'status' => ResourceStatus::Active,
                ]);
                $newPasswords[$email] = $password;
                $mailboxes++;
            }

            $crons += $this->importCrons($directory, $website, $owner);
            $dnsRecords += $this->importDns($directory, $website, $panel);
        }

        $databaseResult = $this->importDatabases($directory, $owner, $domains);
        $databases = $databaseResult['created'];
        $sqlRuns = $databaseResult['queued'];
        $sslFiles = $this->countSslFiles($directory);
        $certs = $this->copyCertificates($directory, $domains);
        $passwordFile = $this->writePasswords($newPasswords);

        $this->copyFiles($directory, $domains);

        return [
            'panel' => $panel,
            'domains' => $domains,
            'websites' => $websites,
            'mailboxes' => $mailboxes,
            'databases' => $databases,
            'sql_runs' => $sqlRuns,
            'crons' => $crons,
            'dns_records' => $dnsRecords,
            'ssl_files' => $sslFiles,
            'certs_copied' => $certs,
            'password_file' => $passwordFile,
            'note' => 'SQL dumps are copied and queued as database host tasks; each imported database user gets its grants. Cron jobs and DNS records come over. The old mailbox passwords cannot be read from a cPanel archive, so every new mailbox has a new password; they are in '.($passwordFile ?? 'no file').'. Certificate files are copied to storage; they must still be installed and renewed with AutoSSL. Copy files with FTP if the archive holds several domains.',
        ];
    }

    /**
     * Read an archive and report what an import would make. Nothing is created
     * and no account changes.
     *
     * @return array{panel: string, domains: array<int, string>, websites: int, known: array<int, string>, mailboxes: int, sql_files: int}
     */
    public function preview(string $archivePath): array
    {
        $directory = storage_path('app/private/imports/preview-'.Str::random(12));

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        try {
            (new PharData($archivePath))->extractTo($directory);
        } catch (Throwable) {
            throw ValidationException::withMessages(['archive' => 'The archive could not be opened. Use a tar.gz backup file.']);
        }

        $panel = is_dir($directory.'/homedir') || is_dir($directory.'/cp') ? 'cpanel' : 'directadmin';
        $domains = $this->domains($directory, $panel);
        $known = Website::query()->whereIn('domain', $domains)->pluck('domain')->all();
        $mailboxes = 0;

        foreach (array_slice($domains, 0, 10) as $domain) {
            $mailboxes += count($this->mailboxes($directory, $domain, $panel));
        }

        $sql = count(glob($directory.'/mysql/*.sql') ?: []);

        foreach ($domains as $domain) {
            $sql += count(glob($directory.'/domains/'.$domain.'/mysql/*.sql') ?: []);
        }

        return [
            'panel' => $panel,
            'domains' => $domains,
            'websites' => count(array_diff($domains, $known)),
            'known' => array_values($known),
            'mailboxes' => $mailboxes,
            'sql_files' => $sql,
        ];
    }

    /**
     * Write the new mailbox passwords for the operator, readable by root only.
     *
     * @param  array<string, string>  $passwords
     */
    private function writePasswords(array $passwords): ?string
    {
        if ($passwords === []) {
            return null;
        }

        $directory = storage_path('app/private/imports');

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $path = $directory.'/mail-passwords-'.now()->format('Ymd-His').'.txt';
        $lines = [];

        foreach ($passwords as $email => $password) {
            $lines[] = $email.' '.$password;
        }

        file_put_contents($path, implode("\n", $lines)."\n");
        @chmod($path, 0600);

        return $path;
    }

    /**
     * @return array<int, string>
     */
    private function domains(string $directory, string $panel): array
    {
        $found = [];

        $mailRoot = $directory.'/homedir/mail';

        if (is_dir($mailRoot)) {
            foreach (scandir($mailRoot) ?: [] as $name) {
                if ($this->looksLikeDomain($name) && is_dir($mailRoot.'/'.$name)) {
                    $found[$name] = $name;
                }
            }
        }

        $domainRoot = $directory.'/domains';

        if (is_dir($domainRoot)) {
            foreach (scandir($domainRoot) ?: [] as $name) {
                if ($this->looksLikeDomain($name) && is_dir($domainRoot.'/'.$name)) {
                    $found[$name] = $name;
                }
            }
        }

        if (is_dir($directory.'/homedir')) {
            foreach (scandir($directory.'/homedir') ?: [] as $name) {
                if ($this->looksLikeDomain($name) && is_dir($directory.'/homedir/'.$name)) {
                    $found[$name] = $name;
                }
            }
        }

        return array_values($found);
    }

    /**
     * @return array<int, string>
     */
    private function mailboxes(string $directory, string $domain, string $panel): array
    {
        $root = $panel === 'cpanel'
            ? $directory.'/homedir/mail/'.$domain
            : $directory.'/domains/'.$domain.'/imap';

        $found = [];

        if (! is_dir($root)) {
            return $found;
        }

        foreach (scandir($root) ?: [] as $name) {
            if ($name === '.' || $name === '..' || ! is_dir($root.'/'.$name)) {
                continue;
            }

            $found[] = $name.'@'.$domain;
        }

        return $found;
    }

    /**
     * @param  array<int, string>  $domains
     */
    private function copyFiles(string $directory, array $domains): void
    {
        if (count($domains) !== 1) {
            return;
        }

        $source = is_dir($directory.'/homedir/public_html')
            ? $directory.'/homedir/public_html'
            : $directory.'/domains/'.$domains[0].'/public_html';

        if (! is_dir($source)) {
            return;
        }

        $target = storage_path('app/private/sites/'.$domains[0]);

        if (! is_dir($target)) {
            mkdir($target, 0755, true);
        }

        foreach (scandir($source) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $from = $source.'/'.$name;
            $to = $target.'/'.$name;

            is_dir($from) ? @mkdir($to, 0755, true) : @copy($from, $to);
        }
    }

    /**
     * @param  array<int, string>  $domains
     * @return array{created: int, queued: int}
     */
    private function importDatabases(string $directory, User $owner, array $domains): array
    {
        $queued = 0;
        $site = Website::query()->where('domain', $domains[0] ?? '')->first();
        $files = [];

        foreach (glob($directory.'/mysql/*.sql') ?: [] as $file) {
            $files[] = $file;
        }

        foreach ($domains as $domain) {
            foreach (glob($directory.'/domains/'.$domain.'/mysql/*.sql') ?: [] as $file) {
                $files[] = $file;
            }
        }

        $count = 0;

        foreach (array_slice($files, 0, 25) as $file) {
            $base = Str::slug(pathinfo($file, PATHINFO_FILENAME), '_');
            $name = trim(Str::limit(($owner->username ?: 'user').'_'.$base, 60, ''), '_');

            if (DatabaseInstance::query()->where('name', $name)->exists()) {
                continue;
            }

            $database = DatabaseInstance::query()->create([
                'user_id' => $owner->id,
                'name' => $name,
                'engine' => DatabaseEngine::Mysql,
                'username' => Str::limit($name, 24, ''),
                'password' => Str::password(20, symbols: true),
                'charset' => 'utf8mb4',
                'size_mb' => (int) ceil(filesize($file) / 1024 / 1024),
                'status' => ResourceStatus::Active,
            ]);

            $copy = storage_path('app/private/database-dumps/imported/'.$name.'.sql');

            if (! is_dir(dirname($copy))) {
                mkdir(dirname($copy), 0750, true);
            }

            copy($file, $copy);

            $this->tasks->queue($owner, 'database', 'Load the imported database '.$name, [
                'mysql -e '.escapeshellarg(
                    'CREATE USER IF NOT EXISTS '.$this->sqlLiteral($database->username.'@localhost')
                    .' IDENTIFIED BY '.$this->sqlLiteral((string) $database->password),
                ),
                'mysql -e '.escapeshellarg(
                    'GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, REFERENCES, LOCK TABLES ON `'.$name.'`.* TO '.$this->sqlLiteral($database->username.'@localhost'),
                ),
                'mysql '.escapeshellarg($database->name).' < '.escapeshellarg($copy),
            ], $site);
            $queued++;
            $count++;
        }

        return ['created' => $count, 'queued' => $queued];
    }

    private function importCrons(string $directory, Website $website, User $owner): int
    {
        $files = array_filter([
            $directory.'/cron/'.($owner->username ?: ''),
            $directory.'/cron/crontab',
            $directory.'/domains/'.$website->domain.'/cron/'.($owner->username ?: ''),
        ], 'is_file');

        $count = 0;

        foreach ($files as $file) {
            foreach (preg_split('/\R/', (string) file_get_contents($file)) ?: [] as $line) {
                $line = trim($line);

                if ($line === '' || str_starts_with($line, '#') || preg_match('/^[A-Z_]+=/', $line) === 1) {
                    continue;
                }

                if (preg_match('/^(@\w+|(?:[\d*\/,-]+\s+){4}[\d*\/,-]+)\s+(.+)$/', $line, $match) !== 1) {
                    continue;
                }

                CronJob::query()->create([
                    'user_id' => $owner->id,
                    'website_id' => $website->id,
                    'label' => 'Imported cron',
                    'schedule' => trim($match[1]),
                    'command' => trim($match[2]),
                    'enabled' => true,
                ]);

                $count++;

                if ($count >= 50) {
                    return $count;
                }
            }
        }

        return $count;
    }

    private function importDns(string $directory, Website $website, string $panel): int
    {
        $candidates = [
            $directory.'/dns/'.$website->domain.'.db',
            $directory.'/named/'.$website->domain.'.db',
            $directory.'/domains/'.$website->domain.'/dns/'.$website->domain.'.db',
        ];

        foreach ($candidates as $file) {
            if (! is_file($file)) {
                continue;
            }

            $zone = $this->dns->ensure($website);
            $text = (string) file_get_contents($file);

            return $this->dns->import($zone, $text);
        }

        return 0;
    }

    private function countSslFiles(string $directory): int
    {
        $count = 0;

        foreach (['ssl', 'sslcerts', 'domains'] as $folder) {
            $path = $directory.'/'.$folder;

            if (! is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if (in_array(strtolower($file->getExtension()), ['crt', 'key', 'pem'], true)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Copy archived certificate files into panel storage, one folder per domain.
     *
     * @param  array<int, string>  $domains
     */
    private function copyCertificates(string $directory, array $domains): int
    {
        $count = 0;

        foreach (['ssl', 'sslcerts', 'domains'] as $folder) {
            $path = $directory.'/'.$folder;

            if (! is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if (! in_array(strtolower($file->getExtension()), ['crt', 'key', 'pem'], true)) {
                    continue;
                }

                $domain = $this->domainForPath($file->getPathname(), $domains);
                $target = storage_path('app/private/ssl/imported/'.$domain);

                if (! is_dir($target)) {
                    mkdir($target, 0750, true);
                }

                if (@copy($file->getPathname(), $target.'/'.$file->getFilename())) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * @param  array<int, string>  $domains
     */
    private function domainForPath(string $path, array $domains): string
    {
        foreach ($domains as $domain) {
            if (str_contains($path, $domain)) {
                return $domain;
            }
        }

        return $domains[0] ?? 'unmatched';
    }

    private function looksLikeDomain(string $name): bool
    {
        return preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $name) === 1;
    }

    private function sqlLiteral(string $value): string
    {
        return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $value)."'";
    }
}
