<?php

namespace App\Services;

use App\Enums\ResourceStatus;
use App\Enums\WebServerEngine;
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
    ) {}

    /**
     * @return array{panel: string, domains: array<int, string>, websites: int, mailboxes: int, note: string}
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

        foreach (array_slice($domains, 0, 10) as $domain) {
            if (Website::query()->where('domain', $domain)->exists()) {
                continue;
            }

            $website = Website::query()->create([
                'user_id' => $owner->id,
                'domain' => $domain,
                'engine' => WebServerEngine::Hybrid,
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

                MailAccount::query()->create([
                    'user_id' => $owner->id,
                    'email' => $email,
                    'domain' => $domain,
                    'quota_mb' => 1024,
                    'password' => Str::password(18, symbols: true),
                    'status' => ResourceStatus::Active,
                ]);
                $mailboxes++;
            }
        }

        $this->copyFiles($directory, $domains);

        return [
            'panel' => $panel,
            'domains' => $domains,
            'websites' => $websites,
            'mailboxes' => $mailboxes,
            'note' => 'Databases, cron jobs and SSL files are not imported. Copy files with FTP if the archive holds several domains.',
        ];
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

        if ($found === [] && $panel === 'cpanel' && is_dir($directory.'/homedir/public_html')) {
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

    private function looksLikeDomain(string $name): bool
    {
        return preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $name) === 1;
    }
}
