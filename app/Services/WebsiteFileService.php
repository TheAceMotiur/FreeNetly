<?php

namespace App\Services;

use App\Models\Website;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * File manager work inside one website root. Every path is resolved and
 * checked against the root, so ".." and absolute paths cannot escape it.
 */
class WebsiteFileService
{
    public function root(Website $website): string
    {
        if ($website->document_root !== '' && is_dir($website->document_root)) {
            return rtrim($website->document_root, '/');
        }

        $root = storage_path((string) config('panel.files.root').'/'.$website->domain);

        if (! is_dir($root)) {
            mkdir($root, 0755, true);
        }

        return $root;
    }

    /**
     * @return array{path: string, parent: string|null, entries: array<int, array<string, mixed>>}
     */
    public function listing(Website $website, string $path = ''): array
    {
        $directory = $this->resolve($website, $path);

        if (! is_dir($directory)) {
            throw ValidationException::withMessages(['path' => 'This folder does not exist.']);
        }

        $entries = [];

        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $full = $directory.'/'.$name;
            $entries[] = [
                'name' => $name,
                'path' => ltrim($this->relative($website, $full), '/'),
                'directory' => is_dir($full),
                'size' => is_file($full) ? (int) filesize($full) : 0,
                'modified' => date('c', (int) filemtime($full)),
                'writable' => is_writable($full),
            ];
        }

        usort($entries, static fn (array $a, array $b): int => ($b['directory'] <=> $a['directory']) ?: strcasecmp($a['name'], $b['name']));

        return [
            'path' => $path === '' ? '' : trim($path, '/'),
            'parent' => $this->parentOf($path),
            'entries' => $entries,
        ];
    }

    public function read(Website $website, string $path): string
    {
        $file = $this->resolve($website, $path);

        if (! is_file($file)) {
            throw ValidationException::withMessages(['path' => 'This file does not exist.']);
        }

        if (filesize($file) > 2 * 1024 * 1024) {
            throw ValidationException::withMessages(['path' => 'The editor opens files up to 2 MB. Download larger files with FTP.']);
        }

        return (string) file_get_contents($file);
    }

    public function write(Website $website, string $path, string $content): string
    {
        $file = $this->resolve($website, $path);

        if (is_dir($file)) {
            throw ValidationException::withMessages(['path' => 'This path is a folder.']);
        }

        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }

        file_put_contents($file, $content);

        return $this->relative($website, $file);
    }

    public function mkdir(Website $website, string $path): string
    {
        $directory = $this->resolve($website, $path);

        if (file_exists($directory)) {
            throw ValidationException::withMessages(['path' => 'This name is already used.']);
        }

        mkdir($directory, 0755, true);

        return $this->relative($website, $directory);
    }

    public function upload(Website $website, string $directory, UploadedFile $file): string
    {
        $max = (int) config('panel.files.max_upload_mb', 20);

        if ($file->getSize() > $max * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => 'The upload limit is '.$max.' MB.']);
        }

        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName()) ?: 'upload.bin';
        $target = rtrim($directory, '/').'/'.$name;
        $path = $this->resolve($website, ltrim($target, '/'));
        $file->move(dirname($path), basename($path));

        return ltrim($target, '/');
    }

    public function delete(Website $website, string $path): void
    {
        if (trim($path, '/') === '') {
            throw ValidationException::withMessages(['path' => 'The website root cannot be deleted.']);
        }

        $target = $this->resolve($website, $path);

        if (is_dir($target)) {
            $this->removeDirectory($target);

            return;
        }

        if (is_file($target)) {
            unlink($target);
        }
    }

    public function rename(Website $website, string $from, string $to): string
    {
        $source = $this->resolve($website, $from);

        if (! file_exists($source)) {
            throw ValidationException::withMessages(['path' => 'This item does not exist.']);
        }

        $target = $this->resolve($website, $to);

        if (file_exists($target)) {
            throw ValidationException::withMessages(['to' => 'This name is already used.']);
        }

        rename($source, $target);

        return $this->relative($website, $target);
    }

    public function compress(Website $website, array $paths, string $archive): string
    {
        $name = trim($archive) !== '' ? trim($archive) : 'archive-'.date('Ymd-His').'.zip';

        if (! str_ends_with(strtolower($name), '.zip')) {
            $name .= '.zip';
        }

        $target = $this->resolve($website, $name);

        if (file_exists($target)) {
            throw ValidationException::withMessages(['archive' => 'This archive name is already used.']);
        }

        $zip = new \ZipArchive;

        if ($zip->open($target, \ZipArchive::CREATE) !== true) {
            throw ValidationException::withMessages(['archive' => 'The archive could not be made.']);
        }

        foreach ($paths as $path) {
            $full = $this->resolve($website, (string) $path);

            if (is_file($full)) {
                $zip->addFile($full, basename($full));
            } elseif (is_dir($full)) {
                $this->addDirectory($zip, $full, basename($full));
            }
        }

        $zip->close();

        return ltrim($this->relative($website, $target), '/');
    }

    public function extract(Website $website, string $archive, string $into = ''): int
    {
        $file = $this->resolve($website, $archive);

        if (! is_file($file)) {
            throw ValidationException::withMessages(['archive' => 'This archive does not exist.']);
        }

        $folder = $into === '' ? dirname($file) : $this->resolve($website, $into);

        if (! is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        $zip = new \ZipArchive;

        if ($zip->open($file) !== true) {
            throw ValidationException::withMessages(['archive' => 'Only zip archives open in the panel.']);
        }

        $count = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);

            if (str_contains($name, '..') || str_starts_with($name, '/')) {
                continue;
            }

            $destination = $folder.'/'.$name;

            if (str_ends_with($name, '/')) {
                mkdir($destination, 0755, true);

                continue;
            }

            if (! is_dir(dirname($destination))) {
                mkdir(dirname($destination), 0755, true);
            }

            file_put_contents($destination, (string) $zip->getFromIndex($index));
            $count++;
        }

        $zip->close();

        return $count;
    }

    public function chmod(Website $website, string $path, int $mode): string
    {
        if ($mode < 0600 || $mode > 0777) {
            throw ValidationException::withMessages(['mode' => 'Use a permission between 600 and 777.']);
        }

        $target = $this->resolve($website, $path);

        if (! file_exists($target)) {
            throw ValidationException::withMessages(['path' => 'This item does not exist.']);
        }

        chmod($target, $mode);

        return decoct($mode);
    }

    /**
     * @return array<int, array{name: string, path: string, match: string}>
     */
    public function search(Website $website, string $query, int $limit = 50): array
    {
        $query = trim($query);

        if (strlen($query) < 2) {
            throw ValidationException::withMessages(['query' => 'Use at least two characters.']);
        }

        $root = rtrim($this->root($website), '/');
        $found = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if (count($found) >= $limit || $file->getSize() > 1024 * 1024) {
                continue;
            }

            $match = null;

            if (stripos($file->getFilename(), $query) !== false) {
                $match = 'name';
            } elseif ($file->isFile() && $this->looksTextual($file->getPathname())) {
                $contents = (string) @file_get_contents($file->getPathname());

                if (stripos($contents, $query) !== false) {
                    $line = 0;
                    foreach (preg_split('/\R/', $contents) ?: [] as $index => $row) {
                        if (stripos($row, $query) !== false) {
                            $line = $index + 1;
                            break;
                        }
                    }
                    $match = 'line '.$line;
                }
            }

            if ($match !== null) {
                $found[] = [
                    'name' => $file->getFilename(),
                    'path' => ltrim(str_replace($root, '', $file->getPathname()), '/'),
                    'match' => $match,
                ];
            }
        }

        return $found;
    }

    public function trash(Website $website, string $path): string
    {
        $source = $this->resolve($website, $path);

        if (! file_exists($source)) {
            throw ValidationException::withMessages(['path' => 'This item does not exist.']);
        }

        $trash = $this->root($website).'/.trash';

        if (! is_dir($trash)) {
            mkdir($trash, 0755, true);
        }

        $name = date('Ymd-His').'-'.basename($source);
        rename($source, $trash.'/'.$name);

        return $name;
    }

    /**
     * @return array<int, string>
     */
    public function trashListing(Website $website): array
    {
        $trash = $this->root($website).'/.trash';

        if (! is_dir($trash)) {
            return [];
        }

        return array_values(array_diff(scandir($trash) ?: [], ['.', '..'])) ?: [];
    }

    public function restoreTrash(Website $website, string $name): string
    {
        $name = basename($name);
        $from = $this->root($website).'/.trash/'.$name;

        if (! file_exists($from)) {
            throw ValidationException::withMessages(['name' => 'This item is not in the trash.']);
        }

        $target = $this->root($website).'/'.preg_replace('/^\d{8}-\d{6}-/', '', $name);

        if (file_exists($target)) {
            throw ValidationException::withMessages(['name' => 'A file with this name exists again.']);
        }

        rename($from, $target);

        return basename($target);
    }

    /**
     * Delete trash items older than the given days. Returns the number removed.
     */
    public function purgeTrash(Website $website, int $days = 30): int
    {
        $trash = $this->root($website).'/.trash';

        if (! is_dir($trash)) {
            return 0;
        }

        $cutoff = now()->subDays(max(1, $days))->getTimestamp();
        $removed = 0;

        foreach (array_diff(scandir($trash) ?: [], ['.', '..']) as $name) {
            $path = $trash.'/'.$name;

            if ((int) filemtime($path) > $cutoff) {
                continue;
            }

            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
            $removed++;
        }

        return $removed;
    }

    /**
     * The chown command for the host worker. Files written by the panel can
     * end up owned by the panel user, and PHP then cannot write them.
     */
    public function ownershipCommand(Website $website): string
    {
        $user = $website->user?->username ?: 'www-data';

        return 'chown -R '.escapeshellarg($user).':'.escapeshellarg($user).' '.escapeshellarg(rtrim($this->root($website), '/'));
    }

    public function copyTo(Website $from, Website $to): int
    {
        $source = rtrim($this->root($from), '/');
        $target = rtrim($this->root($to), '/');
        $count = 0;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relative = ltrim(str_replace($source, '', $item->getPathname()), '/');
            $destination = $target.'/'.$relative;

            if ($item->isDir()) {
                if (! is_dir($destination)) {
                    mkdir($destination, 0755, true);
                }

                continue;
            }

            if (! is_dir(dirname($destination))) {
                mkdir(dirname($destination), 0755, true);
            }

            copy($item->getPathname(), $destination);
            $count++;
        }

        return $count;
    }

    public function sizeMb(Website $website): int
    {
        return (int) ceil($this->directorySize($this->root($website)) / 1024 / 1024);
    }

    public function resolve(Website $website, string $path): string
    {
        $path = str_replace('\\', '/', $path);

        if (str_contains($path, "\0")) {
            throw ValidationException::withMessages(['path' => 'This path is not valid.']);
        }

        $parts = explode('/', trim($path, '/'));

        if (in_array('..', $parts, true)) {
            throw ValidationException::withMessages(['path' => 'This path leaves the website folder.']);
        }

        $root = rtrim($this->root($website), '/');
        $target = $root.($path === '' ? '' : '/'.ltrim($path, '/'));

        $realRoot = realpath($root) ?: $root;
        $realTarget = realpath($target);

        if ($realTarget !== false && ! str_starts_with($realTarget, $realRoot)) {
            throw ValidationException::withMessages(['path' => 'This path leaves the website folder.']);
        }

        if ($realTarget === false) {
            $parent = realpath(dirname($target));

            if ($parent !== false && ! str_starts_with($parent, $realRoot)) {
                throw ValidationException::withMessages(['path' => 'This path leaves the website folder.']);
            }
        }

        return $target;
    }

    private function addDirectory(\ZipArchive $zip, string $directory, string $prefix): void
    {
        $zip->addEmptyDir($prefix);

        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $path = $directory.'/'.$name;

            if (is_dir($path)) {
                $this->addDirectory($zip, $path, $prefix.'/'.$name);

                continue;
            }

            $zip->addFile($path, $prefix.'/'.$name);
        }
    }

    private function looksTextual(string $path): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($extension, ['php', 'html', 'htm', 'css', 'js', 'json', 'txt', 'md', 'xml', 'yml', 'yaml', 'env', 'ini', 'conf', 'sql', 'sh'], true);
    }

    private function relative(Website $website, string $full): string
    {
        $root = str_replace('\\', '/', rtrim(realpath($this->root($website)) ?: $this->root($website), '/'));
        $full = str_replace('\\', '/', $full);

        return '/'.ltrim(str_replace($root, '', $full), '/');
    }

    private function parentOf(string $path): ?string
    {
        $path = trim($path, '/');

        if ($path === '' || ! str_contains($path, '/')) {
            return null;
        }

        return trim(substr($path, 0, (int) strrpos($path, '/')), '/');
    }

    private function removeDirectory(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $path = $directory.'/'.$name;

            if (is_dir($path) && ! is_link($path)) {
                $this->removeDirectory($path);

                continue;
            }

            unlink($path);
        }

        rmdir($directory);
    }

    private function directorySize(string $directory): int
    {
        $size = 0;

        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $path = $directory.'/'.$name;
            $size += is_dir($path) ? $this->directorySize($path) : (is_file($path) ? (int) filesize($path) : 0);
        }

        return $size;
    }
}
