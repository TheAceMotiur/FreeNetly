<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

/**
 * Creates simple backups of the database and private files (ticket
 * attachments, etc.) as a ZIP file under storage/app/backups.
 */
class BackupService
{
    public function directory(): string
    {
        return storage_path('app/backups');
    }

    /**
     * Create a backup ZIP and return its file name. Returns null on failure.
     */
    public function create(): ?string
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }

        $dir = $this->directory();
        File::ensureDirectoryExists($dir);

        $stamp = now()->format('Ymd-His');
        $name = 'backup-'.$stamp.'.zip';
        $path = $dir.DIRECTORY_SEPARATOR.$name;

        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return null;
        }

        $notes = [];

        // Database: SQLite is copied as a file. MySQL is dumped with mysqldump if it exists.
        $connection = (string) config('database.default');
        $driver = (string) config('database.connections.'.$connection.'.driver', '');

        if ($driver === 'sqlite') {
            $database = (string) config('database.connections.sqlite.database');

            if ($database !== '' && $database !== ':memory:' && is_file($database)) {
                $zip->addFile($database, 'database/database.sqlite');
            } else {
                $notes[] = 'SQLite database file was not found (or is in memory).';
            }
        } elseif ($driver === 'mysql') {
            $dump = $this->mysqldump();

            if ($dump !== null) {
                $zip->addFromString('database/database.sql', $dump);
            } else {
                $notes[] = 'mysqldump was not available, so the database is not in this backup.';
            }
        } else {
            $notes[] = 'Backup of the '.$driver.' database is not supported. Copy it from your hosting panel.';
        }

        foreach (['private' => 'files/private', 'public' => 'files/public'] as $diskFolder => $zipFolder) {
            $source = storage_path('app/'.$diskFolder);

            if (! is_dir($source)) {
                continue;
            }

            foreach (File::allFiles($source) as $file) {
                $relative = str_replace('\\', '/', $file->getRelativePathname());
                $zip->addFile($file->getPathname(), $zipFolder.'/'.$relative);
            }
        }

        $zip->addFromString('manifest.txt', implode("\n", array_merge([
            'FreeNetly backup',
            'Created: '.now()->toDateTimeString(),
            'App: '.config('app.name'),
        ], $notes))."\n");

        $zip->close();

        $this->prune();

        return $name;
    }

    /**
     * @return list<array{name: string, size: int, created: int}>
     */
    public function list(): array
    {
        $dir = $this->directory();

        if (! is_dir($dir)) {
            return [];
        }

        $files = [];

        foreach (File::files($dir) as $file) {
            if (str_ends_with($file->getFilename(), '.zip')) {
                $files[] = [
                    'name' => $file->getFilename(),
                    'size' => $file->getSize(),
                    'created' => $file->getMTime(),
                ];
            }
        }

        usort($files, fn ($a, $b) => $b['created'] <=> $a['created']);

        return $files;
    }

    public function pathFor(string $name): ?string
    {
        if (! preg_match('/^backup-[0-9]{8}-[0-9]{6}\.zip$/', $name)) {
            return null;
        }

        $path = $this->directory().DIRECTORY_SEPARATOR.$name;

        return is_file($path) ? $path : null;
    }

    /**
     * Keep the newest seven backups and remove ones older than 7 days.
     */
    public function prune(): void
    {
        $files = $this->list();

        foreach ($files as $index => $file) {
            $old = $file['created'] < now()->subDays(7)->getTimestamp();

            if ($index >= 7 || $old) {
                @unlink($this->directory().DIRECTORY_SEPARATOR.$file['name']);
            }
        }
    }

    private function mysqldump(): ?string
    {
        try {
            $config = config('database.connections.mysql');
            $binary = config('database.mysqldump_binary', 'mysqldump');

            $process = new Process([
                $binary,
                '-h', (string) ($config['host'] ?? '127.0.0.1'),
                '-P', (string) ($config['port'] ?? '3306'),
                '-u', (string) ($config['username'] ?? ''),
                (string) ($config['database'] ?? ''),
            ], null, [
                'MYSQL_PWD' => (string) ($config['password'] ?? ''),
            ]);

            $process->setTimeout(120);
            $process->run();

            return $process->isSuccessful() ? $process->getOutput() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
