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

    private function relative(Website $website, string $full): string
    {
        $root = rtrim(realpath($this->root($website)) ?: $this->root($website), '/');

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
