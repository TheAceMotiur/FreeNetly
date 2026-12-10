<?php

namespace App\Services;

use RuntimeException;
use Throwable;

/**
 * Copies generated virtual hosts into the web server directories, enables
 * them, and keeps a backup so a failed install can put the old files back.
 */
final class HostConfigWriter
{
    private const BACKUP_DIRECTORY = 'installer-backups';

    /**
     * @return array{written: int, enabled: int}
     */
    public function apply(array $files): array
    {
        $written = 0;
        $enabled = 0;

        foreach ($files as $path => $contents) {
            $directory = dirname($path);

            if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
                throw new RuntimeException('The directory '.$directory.' could not be created.');
            }

            if (@file_put_contents($path, $contents) === false) {
                throw new RuntimeException('The file '.$path.' could not be written.');
            }

            $written++;

            $link = $this->enabledPath($path);

            if ($link !== null && ! file_exists($link) && ! is_link($link)) {
                $target = $this->relativeTarget($path);

                if (@symlink($target, $link)) {
                    $enabled++;
                }
            }
        }

        return ['written' => $written, 'enabled' => $enabled];
    }

    /**
     * Save every file this install will touch, plus the links it will create.
     */
    public function backup(int|string $installId, array $files): void
    {
        $directory = $this->backupPath($installId);
        $filesDirectory = $directory.'/files';

        if (! is_dir($filesDirectory) && ! @mkdir($filesDirectory, 0755, true) && ! is_dir($filesDirectory)) {
            throw new RuntimeException('The backup directory '.$filesDirectory.' could not be created.');
        }

        $manifest = ['files' => [], 'links' => []];
        $index = 0;

        foreach (array_keys($files) as $path) {
            $existed = is_file($path);
            $backup = null;

            if ($existed) {
                $backup = 'files/'.$index.'.bak';
                @copy($path, $directory.'/'.$backup);
            }

            $manifest['files'][] = ['path' => $path, 'existed' => $existed, 'backup' => $backup];

            $link = $this->enabledPath($path);

            if ($link !== null && ! file_exists($link) && ! is_link($link)) {
                $manifest['links'][] = $link;
            }

            $index++;
        }

        @file_put_contents(
            $directory.'/manifest.json',
            (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );
    }

    public function hasBackup(int|string $installId): bool
    {
        return is_file($this->backupPath($installId).'/manifest.json');
    }

    /**
     * Put the files and links back exactly as they were before the install.
     */
    public function restore(int|string $installId): int
    {
        $manifestPath = $this->backupPath($installId).'/manifest.json';

        if (! is_file($manifestPath)) {
            return 0;
        }

        /** @var array{files?: array<int, array{path: string, existed: bool, backup: string|null}>, links?: array<int, string>} $manifest */
        $manifest = (array) json_decode((string) file_get_contents($manifestPath), true);
        $restored = 0;

        foreach ($manifest['files'] ?? [] as $entry) {
            if ($entry['existed']) {
                $source = $this->backupPath($installId).'/'.$entry['backup'];

                if ($entry['backup'] !== null && is_file($source) && @copy($source, $entry['path'])) {
                    $restored++;
                }

                continue;
            }

            if (is_file($entry['path']) && @unlink($entry['path'])) {
                $restored++;
            }
        }

        foreach ($manifest['links'] ?? [] as $link) {
            if ((is_link($link) || is_file($link)) && @unlink($link)) {
                $restored++;
            }
        }

        return $restored;
    }

    public function removeBackup(int|string $installId): void
    {
        try {
            $this->deleteDirectory($this->backupPath($installId));
        } catch (Throwable) {
            // A leftover backup is harmless.
        }
    }

    /**
     * The link the web server reads, or null when this file has no link.
     */
    public function linkPath(string $path): ?string
    {
        return $this->enabledPath($path);
    }

    private function backupPath(int|string $installId): string
    {
        return storage_path('app/'.self::BACKUP_DIRECTORY.'/'.$installId);
    }

    /**
     * The web servers read a second directory of links, so a file only becomes
     * live when its link exists.
     */
    private function enabledPath(string $path): ?string
    {
        return match (true) {
            str_contains($path, '/etc/nginx/sites-available/') => str_replace('/sites-available/', '/sites-enabled/', $path),
            str_contains($path, '/etc/apache2/sites-available/') => str_replace('/sites-available/', '/sites-enabled/', $path),
            str_contains($path, '/etc/apache2/conf-available/') => str_replace('/conf-available/', '/conf-enabled/', $path),
            default => null,
        };
    }

    private function relativeTarget(string $path): string
    {
        $directory = str_contains($path, '/sites-available/') ? 'sites-available' : 'conf-available';

        return '../'.$directory.'/'.basename($path);
    }

    private function deleteDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory.'/'.$entry;

            is_dir($path) ? $this->deleteDirectory($path) : @unlink($path);
        }

        @rmdir($directory);
    }
}
