<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\BackupSchedule;
use App\Models\ManagedDatabase;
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
     * Copy one backup to the place in PANEL_OFFSITE_CMD and remember it.
     */
    public function copyOffsite(Backup $backup): void
    {
        $command = trim((string) config('panel.offsite_command'));

        if ($command === '') {
            throw new RuntimeException('Set PANEL_OFFSITE_CMD in the panel .env file first.');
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
        $days = (int) BackupSchedule::current()->keep_days;

        if ($days <= 0) {
            return 0;
        }

        $limit = now()->subDays($days);
        $removed = 0;

        foreach (Backup::where('created_at', '<', $limit)->get() as $backup) {
            $this->delete($backup);
            $removed++;
        }

        return $removed;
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
