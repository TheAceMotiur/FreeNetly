<?php

namespace App\Services;

use App\Models\DatabaseInstance;
use App\Models\Website;
use App\Models\WebsiteBackup;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Makes the automatic backups of every site that asks for them, keeps the
 * newest few, and copies each archive to the remote target when one is set.
 */
class BackupScheduler
{
    public function __construct(
        private readonly WebsiteBackupService $backups,
        private readonly HostTaskService $tasks,
    ) {}

    /**
     * @return array{made: int, pruned: int, skipped: int, copied: int}
     */
    public function run(): array
    {
        $made = 0;
        $pruned = 0;
        $skipped = 0;
        $copied = 0;

        $sites = Website::query()->whereIn('backup_frequency', ['daily', 'weekly'])->get();

        foreach ($sites as $site) {
            if (! $this->isDue($site)) {
                continue;
            }

            try {
                $backup = $this->backups->create($site);
            } catch (ValidationException) {
                $skipped++;

                continue;
            }

            $made++;
            $pruned += $this->prune($site);

            if (filled($site->backup_target)) {
                $this->copyRemote($site, $backup);
                $copied++;
            }

            if ($site->backup_mail || $site->backup_database) {
                $this->copyParts($site, $backup);
            }
        }

        return ['made' => $made, 'pruned' => $pruned, 'skipped' => $skipped, 'copied' => $copied];
    }

    public function isDue(Website $site): bool
    {
        $hours = $site->backup_frequency === 'weekly' ? 24 * 7 : 24;
        $last = WebsiteBackup::query()->where('website_id', $site->id)->latest('id')->first();

        return $last === null || $last->created_at === null || $last->created_at->lte(now()->subHours($hours - 1));
    }

    public function prune(Website $site): int
    {
        $keep = max(1, (int) $site->backup_keep);
        $old = WebsiteBackup::query()
            ->where('website_id', $site->id)
            ->latest('id')
            ->skip($keep)
            ->take(100)
            ->get();

        foreach ($old as $backup) {
            $this->backups->delete($backup);
        }

        return $old->count();
    }

    private function copyRemote(Website $site, WebsiteBackup $backup): void
    {
        $this->tasks->queue(
            $site->user,
            'backup',
            'Copy backup '.$backup->filename.' of '.$site->domain.' to '.$site->backup_target,
            'rsync -a '.escapeshellarg($this->backups->path($backup)).' '.escapeshellarg((string) $site->backup_target),
            $site,
        );
    }

    /**
     * Mail and database use the same rule as the files: the same schedule, the
     * same keep count and the same remote target.
     */
    private function copyParts(Website $site, WebsiteBackup $backup): void
    {
        $stamp = pathinfo($backup->filename, PATHINFO_FILENAME);
        $directory = $this->backups->directory($site);
        $username = $site->user?->username ?: (string) $site->user_id;
        $commands = [];

        if ($site->backup_mail) {
            $commands[] = 'tar -czf '.escapeshellarg($directory.'/mail-'.$stamp.'.tar.gz')
                .' -C '.escapeshellarg('/var/mail/'.$username).' .';
        }

        if ($site->backup_database) {
            foreach (DatabaseInstance::query()->where('user_id', $site->user_id)->get() as $database) {
                $commands[] = 'mysqldump --single-transaction --routines --triggers -u '.escapeshellarg($database->username)
                    .' -p'.escapeshellarg((string) $database->password).' '.escapeshellarg($database->name)
                    .' | gzip > '.escapeshellarg($directory.'/db-'.$database->name.'-'.$stamp.'.sql.gz');
            }
        }

        if ($commands === []) {
            return;
        }

        if (filled($site->backup_target)) {
            $commands[] = 'rsync -a '.escapeshellarg(rtrim($directory, '/').'/').' '.escapeshellarg((string) $site->backup_target);
        }

        $backup->forceFill(['manifest' => [
            'mail' => (bool) $site->backup_mail,
            'database' => (bool) $site->backup_database,
        ]])->save();

        $this->tasks->queue(
            $site->user,
            'backup',
            'Mail and database part of the backup of '.$site->domain,
            $commands,
            $site,
        );
    }

    public function safeSize(WebsiteBackup $backup): int
    {
        try {
            return (int) (@filesize($this->backups->path($backup)) ?: 0);
        } catch (Throwable) {
            return 0;
        }
    }
}
