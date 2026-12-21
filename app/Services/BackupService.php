<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\BackupRemoteTarget;
use App\Models\BackupSchedule;
use App\Models\DatabaseBackup;
use App\Models\ManagedDatabase;
use App\Models\User;
use App\Models\Website;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Backups are made by the root helper, because it must read every site
 * directory and dump every database. This class only tracks the files.
 */
class BackupService
{
    public function __construct(private readonly PanelHelper $helper) {}

    public function createFull(): Backup
    {
        $databases = ManagedDatabase::pluck('name')->all();
        $output = $this->helper->run('backup:create', ...$databases);

        return $this->record('full', $output, null);
    }

    public function createSite(Website $website): Backup
    {
        $output = $this->helper->run('backup:create-site', $website->domain);

        return $this->record('site', $output, $website->id);
    }

    public function restore(Backup $backup): void
    {
        $this->helper->run('backup:restore', $backup->filename);
    }

    /**
     * Put the whole server back: sites, mail, DNS, Apache, cron and the panel
     * database. The helper keeps a copy of the current state first.
     */
    public function restoreServer(Backup $backup): void
    {
        $this->helper->runLong('backup:restore', $backup->filename, 'server');
    }

    /**
     * Read the archive and extract it to a temporary folder. The live sites
     * are not touched. This proves that a restore can work.
     *
     * @return array{ok: bool, files: int, entries: int, databases: int, tables: int, bytes: int, system: bool}
     */
    public function verify(Backup $backup): array
    {
        $data = json_decode($this->helper->run('backup:verify', $backup->filename), true);

        if (! is_array($data) || empty($data['ok'])) {
            throw new RuntimeException('The helper could not check the backup.');
        }

        $backup->update(['verified_at' => now()]);

        return [
            'ok' => true,
            'files' => (int) ($data['files'] ?? 0),
            'entries' => (int) ($data['entries'] ?? 0),
            'databases' => (int) ($data['databases'] ?? 0),
            'tables' => (int) ($data['tables'] ?? 0),
            'bytes' => (int) ($data['bytes'] ?? 0),
            'system' => (bool) ($data['system'] ?? false),
        ];
    }

    /**
     * A real restore test: every dump goes into a temporary database, the
     * tables are counted, and the temporary database is removed. The live
     * sites do not change.
     *
     * @return array{databases: int, tables: int, seconds: int}
     */
    public function drill(Backup $backup): array
    {
        $data = json_decode($this->helper->runLong('backup:drill', $backup->filename), true);

        if (! is_array($data) || empty($data['ok'])) {
            throw new RuntimeException('The helper could not test the restore.');
        }

        return [
            'databases' => (int) ($data['databases'] ?? 0),
            'tables' => (int) ($data['tables'] ?? 0),
            'seconds' => (int) ($data['seconds'] ?? 0),
        ];
    }

    /**
     * Copy one backup to the saved remote target, or to PANEL_OFFSITE_CMD.
     */
    public function copyOffsite(Backup $backup): void
    {
        $target = BackupRemoteTarget::current();

        if ($target !== null && $target->enabled) {
            $this->copyToTarget($backup, $target);

            return;
        }

        $command = trim((string) config('panel.offsite_command'));

        if ($command === '') {
            throw new RuntimeException('Save an off-site target on the Backups page, or set PANEL_OFFSITE_CMD in the panel .env file first.');
        }

        $line = str_replace('{file}', escapeshellarg($backup->path()), $command);
        $process = Process::fromShellCommandline($line, base_path(), null, null, 900);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput()) ?: 'The off-site copy failed.');
        }

        $backup->update(['offsite_at' => now()]);
    }

    /**
     * Copy one database backup to the saved remote target, or to
     * PANEL_OFFSITE_CMD. It works like a full backup copy.
     */
    public function copyDatabaseOffsite(DatabaseBackup $backup): void
    {
        $target = BackupRemoteTarget::current();

        if ($target !== null && $target->enabled) {
            $this->copyDatabaseToTarget($backup, $target);

            return;
        }

        $command = trim((string) config('panel.offsite_command'));

        if ($command === '') {
            throw new RuntimeException('Save an off-site target on the Backups page, or set PANEL_OFFSITE_CMD in the panel .env file first.');
        }

        $line = str_replace('{file}', escapeshellarg($backup->path()), $command);
        $process = Process::fromShellCommandline($line, base_path(), null, null, 900);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput()) ?: 'The off-site copy failed.');
        }

        $backup->update(['offsite_at' => now()]);
    }

    private function copyDatabaseToTarget(DatabaseBackup $backup, BackupRemoteTarget $target): void
    {
        $prefix = 'RCLONE_CONFIG_FREENETLY_';
        $env = [
            $prefix.'TYPE' => $target->driver,
        ];

        if ($target->driver === 'b2') {
            $env[$prefix.'ACCOUNT'] = $target->access_key;
            $env[$prefix.'KEY'] = $target->secret_key;
        } else {
            $env[$prefix.'PROVIDER'] = filled($target->endpoint) ? 'Other' : 'AWS';
            $env[$prefix.'ACCESS_KEY_ID'] = $target->access_key;
            $env[$prefix.'SECRET_ACCESS_KEY'] = $target->secret_key;

            if (filled($target->region)) {
                $env[$prefix.'REGION'] = $target->region;
            }
        }

        if (filled($target->endpoint)) {
            $env[$prefix.'ENDPOINT'] = $target->endpoint;
        }

        $remote = 'freenetly:'.$target->bucket.'/'.trim((string) $target->path, '/').'/'.$backup->filename;
        $process = new Process(['rclone', 'copyto', $backup->path(), $remote], base_path(), $env, null, 900);
        $process->run();

        $target->update([
            'last_status' => $process->isSuccessful() ? 'ok' : 'failed',
            'last_message' => $process->isSuccessful()
                ? 'Copied '.$backup->filename
                : (trim($process->getErrorOutput()) ?: 'The off-site copy failed.'),
            'last_run_at' => now(),
        ]);

        if (! $process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput()) ?: 'The off-site copy failed. Check that rclone is installed.');
        }

        $backup->update(['offsite_at' => now()]);
    }

    /**
     * Copy with rclone. The target values go in environment variables, so
     * the secret key never shows in the process list.
     */
    private function copyToTarget(Backup $backup, BackupRemoteTarget $target): void
    {
        $prefix = 'RCLONE_CONFIG_FREENETLY_';
        $env = [
            $prefix.'TYPE' => $target->driver,
        ];

        if ($target->driver === 'b2') {
            $env[$prefix.'ACCOUNT'] = $target->access_key;
            $env[$prefix.'KEY'] = $target->secret_key;
        } else {
            $env[$prefix.'PROVIDER'] = filled($target->endpoint) ? 'Other' : 'AWS';
            $env[$prefix.'ACCESS_KEY_ID'] = $target->access_key;
            $env[$prefix.'SECRET_ACCESS_KEY'] = $target->secret_key;

            if (filled($target->region)) {
                $env[$prefix.'REGION'] = $target->region;
            }
        }

        if (filled($target->endpoint)) {
            $env[$prefix.'ENDPOINT'] = $target->endpoint;
        }

        $remote = 'freenetly:'.$target->bucket.'/'.trim((string) $target->path, '/').'/'.$backup->filename;
        $process = new Process([
            'rclone', 'copyto', $backup->path(), $remote,
        ], base_path(), $env, null, 900);
        $process->run();

        $target->update([
            'last_status' => $process->isSuccessful() ? 'ok' : 'failed',
            'last_message' => $process->isSuccessful()
                ? 'Copied '.$backup->filename
                : (trim($process->getErrorOutput()) ?: 'The off-site copy failed.'),
            'last_run_at' => now(),
        ]);

        if (! $process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput()) ?: 'The off-site copy failed. Check that rclone is installed.');
        }

        $backup->update(['offsite_at' => now()]);
    }

    /**
     * Dump one database to a file in the backup folder. The helper writes
     * the file and reports its name.
     */
    public function createDatabaseBackup(ManagedDatabase $database): DatabaseBackup
    {
        $output = $this->helper->run('db:dump', $database->name);
        $lines = array_values(array_filter(array_map('trim', explode("\n", $output))));
        $filename = (string) end($lines);

        if (preg_match('/^db-([a-z][a-z0-9_]{1,24})-[0-9]{8}-[0-9]{6}\.sql$/', $filename, $matches) !== 1
            || $matches[1] !== $database->name) {
            throw new RuntimeException('The helper did not report a database backup file.');
        }

        $path = rtrim((string) config('panel.backup_dir'), '/').'/'.$filename;

        if (! is_file($path)) {
            throw new RuntimeException('The database backup file was not created.');
        }

        return DatabaseBackup::create([
            'managed_database_id' => $database->id,
            'filename' => $filename,
            'size' => (int) filesize($path),
        ]);
    }

    /**
     * Put one database backup file back into its database.
     */
    public function restoreDatabaseBackup(DatabaseBackup $backup): void
    {
        $database = $backup->database;

        if ($database === null) {
            throw new RuntimeException('The database of this backup is gone.');
        }

        if (! is_file($backup->path())) {
            throw new RuntimeException('The database backup file is gone.');
        }

        $this->helper->runLong('db:restore', $backup->filename, $database->name);
    }

    public function deleteDatabaseBackup(DatabaseBackup $backup): void
    {
        $path = $backup->path();

        if (is_file($path)) {
            unlink($path);
        }

        $backup->delete();
    }

    /**
     * Put one database from the archive back. The other sites do not change.
     */
    public function restoreDatabase(Backup $backup, string $database): void
    {
        $this->helper->runLong('backup:restore-db', $backup->filename, $database);
    }

    /**
     * Put one file or folder from the archive back into its site.
     */
    public function restorePath(Backup $backup, string $path): void
    {
        $this->helper->run('backup:extract', $backup->filename, $path);
    }

    /**
     * @return array{entries: int, files: int, databases: list<string>, domains: list<string>}
     */
    public function listing(Backup $backup): array
    {
        $data = json_decode($this->helper->run('backup:list', $backup->filename), true);

        if (! is_array($data)) {
            throw new RuntimeException('The helper could not read the archive.');
        }

        return [
            'entries' => (int) ($data['entries'] ?? 0),
            'files' => (int) ($data['files'] ?? 0),
            'system' => (bool) ($data['system'] ?? false),
            'databases' => array_values(array_filter((array) ($data['databases'] ?? []))),
            'domains' => array_values(array_filter((array) ($data['domains'] ?? []))),
        ];
    }

    /**
     * Remove the backups that are older than the days in the backup plan.
     *
     * @return int Number of removed files.
     */
    public function prune(): int
    {
        $removed = $this->pruneOrphanedSiteBackups();
        $removed += $this->pruneExtraSiteBackups();
        $days = (int) BackupSchedule::current()->keep_days;

        if ($days <= 0) {
            return $removed;
        }

        $limit = now()->subDays($days);

        foreach (Backup::where('created_at', '<', $limit)->get() as $backup) {
            $this->delete($backup);
            $removed++;
        }

        // Database backups follow the same keep days as the site backups.
        foreach (DatabaseBackup::where('created_at', '<', $limit)->get() as $backup) {
            $this->deleteDatabaseBackup($backup);
            $removed++;
        }

        return $removed;
    }

    /**
     * Remove site backups whose website row is gone.
     */
    public function pruneOrphanedSiteBackups(): int
    {
        $removed = 0;

        foreach (Backup::where('kind', 'site')->whereNull('website_id')->get() as $backup) {
            $this->delete($backup);
            $removed++;
        }

        return $removed;
    }

    /**
     * An account may keep only as many site backups as its package allows.
     */
    public function accountLimitError(User $user): ?string
    {
        if ($user->isAdmin()) {
            return null;
        }

        $package = $user->package;

        if ($package === null) {
            return null;
        }

        $limit = (int) $package->backups;
        $count = Backup::where('kind', 'site')
            ->whereHas('website', fn ($query) => $query->where('user_id', $user->id))
            ->count();

        if ($count >= $limit) {
            return 'Your package allows '.$limit.' site '.($limit === 1 ? 'backup' : 'backups')
                .'. Delete an old backup first.';
        }

        return null;
    }

    /**
     * Remove the oldest site backups of an account above its package limit.
     */
    public function pruneExtraSiteBackups(): int
    {
        $removed = 0;

        foreach (User::whereNotNull('package_id')->with('package')->get() as $user) {
            $limit = (int) ($user->package?->backups ?? 0);
            $backups = Backup::where('kind', 'site')
                ->whereHas('website', fn ($query) => $query->where('user_id', $user->id))
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            foreach ($backups->slice($limit) as $backup) {
                $this->delete($backup);
                $removed++;
            }
        }

        return $removed;
    }

    public function deleteForWebsite(int $websiteId): void
    {
        foreach (Backup::where('website_id', $websiteId)->get() as $backup) {
            $this->delete($backup);
        }
    }

    public function delete(Backup $backup): void
    {
        $path = $backup->path();

        if (is_file($path)) {
            unlink($path);
        }

        $backup->delete();
    }

    private function record(string $kind, string $output, ?int $websiteId): Backup
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $output))));
        $filename = (string) end($lines);

        if (preg_match('/^[a-z0-9][a-z0-9.-]*\.tar\.gz$/', $filename) !== 1) {
            throw new RuntimeException('The helper did not report a backup file.');
        }

        $path = rtrim((string) config('panel.backup_dir'), '/').'/'.$filename;

        if (! is_file($path)) {
            throw new RuntimeException('The backup file was not created.');
        }

        return Backup::create([
            'filename' => $filename,
            'kind' => $kind,
            'website_id' => $websiteId,
            'size' => (int) filesize($path),
            'has_system' => str_contains($output, 'system=1'),
        ]);
    }
}
