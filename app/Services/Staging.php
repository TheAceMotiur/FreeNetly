<?php

namespace App\Services;

use App\Models\CronJob;
use App\Models\FtpAccount;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\ManagedDatabase;
use App\Models\ParkedDomain;
use App\Models\Website;
use RuntimeException;
use Throwable;

/**
 * Remove a staging copy: the site, its files, its staging database and its
 * backups. The live site stays as it is.
 */
class Staging
{
    public function __construct(
        private readonly ApacheSites $sites,
        private readonly Subdomains $subdomains,
        private readonly ManagedDatabases $databases,
        private readonly BackupService $backups,
    ) {}

    /**
     * @return list<string> Problems that did not stop the removal.
     */
    public function remove(Website $website, bool $deleteFiles = false): array
    {
        if ($website->staging_source_id === null) {
            throw new RuntimeException('This website is not a staging copy.');
        }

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
            throw new RuntimeException('Remove the '.implode(', ', $dependencies).' of '.$website->domain.' first. They belong to this site.');
        }

        $problems = [];

        try {
            $this->subdomains->removeForWebsite($website);
        } catch (Throwable $exception) {
            report($exception);
            $problems[] = $exception->getMessage();
        }

        try {
            $this->sites->delete($website->domain, $deleteFiles);
        } catch (Throwable $exception) {
            report($exception);
            $problems[] = $exception->getMessage();

            // Keep the row when Apache fails, so the copy can be removed later.
            return $problems;
        }

        $this->backups->deleteForWebsite($website->id);

        $name = (string) $website->staging_database;

        if ($name !== '') {
            $database = ManagedDatabase::where('user_id', $website->user_id)->where('name', $name)->first();

            if ($database !== null) {
                try {
                    foreach ($database->remoteHosts()->pluck('host')->all() as $host) {
                        $this->databases->dropRemoteHost($database->name, $host);
                    }

                    $this->databases->drop($database->name, $database->username);
                    $database->remoteHosts()->delete();
                    $database->delete();
                } catch (Throwable $exception) {
                    report($exception);
                    $problems[] = $exception->getMessage();

                    // Keep the row when the database stays, so its name is known.
                    return $problems;
                }
            }
        }

        $website->delete();

        Audit::log('site.staging.remove', 'Removed staging copy '.$website->domain);

        return $problems;
    }

    /**
     * Remove staging copies older than panel.staging_keep_days days.
     */
    public function prune(?int $days = null): int
    {
        $days = $days ?? (int) config('panel.staging_keep_days', 14);

        if ($days <= 0) {
            return 0;
        }

        $limit = now()->subDays($days);
        $removed = 0;

        foreach (Website::whereNotNull('staging_source_id')->where('created_at', '<', $limit)->get() as $website) {
            $id = $website->id;

            try {
                $this->remove($website);
            } catch (Throwable $exception) {
                report($exception);
            }

            if (! Website::whereKey($id)->exists()) {
                $removed++;
            }
        }

        return $removed;
    }
}
