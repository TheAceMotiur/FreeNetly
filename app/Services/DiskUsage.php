<?php

namespace App\Services;

use App\Models\User;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * Measures the disk an account really uses: its website folders plus its
 * database sizes. A folder that is not on this machine counts as zero, so the
 * panel never reports space it did not see.
 */
final class DiskUsage
{
    private const BYTES_PER_MB = 1048576;

    public function forUser(User $user): int
    {
        $bytes = 0;

        foreach ($this->rootsFor($user) as $root) {
            $bytes += $this->bytesForPath($root);
        }

        $databaseMb = (int) $user->databases()->sum('size_mb');

        return (int) ceil($bytes / self::BYTES_PER_MB) + $databaseMb;
    }

    public function megabytesForPath(string $path): int
    {
        return (int) ceil($this->bytesForPath($path) / self::BYTES_PER_MB);
    }

    /**
     * Files in the account folders, the way a hosting quota counts inodes.
     */
    public function inodesForUser(User $user): int
    {
        $total = 0;

        foreach ($this->rootsFor($user) as $root) {
            $total += $this->inodesForPath($root);
        }

        return $total;
    }

    public function inodesForPath(string $path): int
    {
        if ($path === '' || is_link($path) || ! is_dir($path) || ! is_readable($path)) {
            return 0;
        }

        $total = 0;

        try {
            $entries = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST,
            );

            /** @var SplFileInfo $entry */
            foreach ($entries as $entry) {
                if (! $entry->isLink()) {
                    $total++;
                }
            }
        } catch (Throwable) {
            return $total;
        }

        return $total;
    }

    /**
     * A site lives in its document root on a host. On a machine without that
     * path the panel keeps the files in its own folder, so count that instead.
     *
     * @return array<int, string>
     */
    private function rootsFor(User $user): array
    {
        $roots = [];

        foreach ($user->websites()->get(['document_root', 'domain']) as $website) {
            $documentRoot = (string) $website->document_root;

            if ($documentRoot !== '' && is_dir($documentRoot)) {
                $roots[] = $documentRoot;

                continue;
            }

            $roots[] = storage_path((string) config('panel.files.root').'/'.$website->domain);
        }

        return $roots;
    }

    private function bytesForPath(string $path): int
    {
        if ($path === '' || is_link($path) || ! is_dir($path) || ! is_readable($path)) {
            return 0;
        }

        $total = 0;

        try {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY,
            );

            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                if ($file->isFile() && ! $file->isLink()) {
                    $total += $file->getSize();
                }
            }
        } catch (Throwable) {
            return $total;
        }

        return $total;
    }
}
