<?php

namespace App\Services;

use App\Models\WebsiteBackup;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Reads one archive: list its entries and put one file or one folder back.
 * A full restore stays in BackupManager; this is the small "I lost a file"
 * repair.
 */
class BackupArchive
{
    public function __construct(private readonly WebsiteBackupService $backups) {}

    /**
     * @return array<int, array{path: string, size: int, directory: bool}>
     */
    public function entries(WebsiteBackup $backup, ?string $search = null, int $limit = 500): array
    {
        $zip = $this->open($backup);
        $search = $search === null ? null : strtolower(trim($search));
        $rows = [];

        for ($index = 0; $index < $zip->numFiles && count($rows) < $limit; $index++) {
            $name = (string) $zip->getNameIndex($index);
            $stat = $zip->statIndex($index);

            if ($search !== null && $search !== '' && ! str_contains(strtolower($name), $search)) {
                continue;
            }

            $rows[] = [
                'path' => $name,
                'size' => (int) ($stat['size'] ?? 0),
                'directory' => str_ends_with($name, '/'),
            ];
        }

        $zip->close();

        return $rows;
    }

    /**
     * Restore one entry. A folder path restores every file under it.
     *
     * @return int Number of files written.
     */
    public function restore(WebsiteBackup $backup, string $path): int
    {
        $path = ltrim(str_replace('\\', '/', trim($path)), '/');

        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
            throw ValidationException::withMessages(['path' => 'Choose a file or folder from the archive.']);
        }

        $zip = $this->open($backup);
        $target = rtrim($this->backups->source($backup->website), '/');
        $written = 0;
        $found = false;
        $prefix = str_ends_with($path, '/') ? $path : $path.'/';

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);

            if ($name !== $path && ! str_starts_with($name, $prefix)) {
                continue;
            }

            $found = true;

            if (str_contains($name, '..') || str_ends_with($name, '/')) {
                continue;
            }

            $file = $target.'/'.$name;

            if (! is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }

            file_put_contents($file, (string) $zip->getFromIndex($index));
            $written++;
        }

        $zip->close();

        if (! $found) {
            throw ValidationException::withMessages(['path' => 'This path is not in the archive.']);
        }

        if ($written === 0) {
            throw ValidationException::withMessages(['path' => 'The archive holds a folder here, not a file.']);
        }

        app(Auditor::class)->record(
            $backup->user ?? $backup->website->user,
            'backup.file_restore',
            $backup->website,
            ['backup' => $backup->id, 'path' => $path, 'files' => $written],
        );

        return $written;
    }

    private function open(WebsiteBackup $backup): ZipArchive
    {
        $file = $this->backups->path($backup);

        if (! is_file($file)) {
            throw ValidationException::withMessages(['backup' => 'The archive file is not on this server any more.']);
        }

        $zip = new ZipArchive;

        if ($zip->open($file) !== true) {
            throw ValidationException::withMessages(['backup' => 'The archive could not be opened.']);
        }

        return $zip;
    }
}
