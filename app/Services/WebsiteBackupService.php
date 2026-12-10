<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;
use ZipArchive;

/**
 * Writes, restores and deletes zip archives of one website folder.
 *
 * Every archive is stored under storage/app/private/backups/<site id>/, away
 * from the panel code and outside the site folder it copies.
 */
final class WebsiteBackupService
{
    /**
     * @return Collection<int, WebsiteBackup>
     */
    public function forWebsite(Website $website): Collection
    {
        return WebsiteBackup::query()
            ->where('website_id', $website->id)
            ->latest('id')
            ->get();
    }

    public function create(Website $website, ?User $actor = null): WebsiteBackup
    {
        $source = $this->source($website);

        if (! is_dir($source) || ! is_readable($source)) {
            throw ValidationException::withMessages([
                'backup' => 'The folder '.$source.' is not on this server, so no backup was made.',
            ]);
        }

        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages([
                'backup' => 'The PHP zip extension is not loaded, so the panel cannot write an archive.',
            ]);
        }

        $directory = $this->directory($website);

        if (! is_dir($directory) && ! @mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw ValidationException::withMessages([
                'backup' => 'The backup folder '.$directory.' could not be created.',
            ]);
        }

        $filename = now()->format('Ymd-His').'.zip';
        $path = $directory.'/'.$filename;
        $files = $this->addToArchive($source, $path);

        if ($files === 0) {
            throw ValidationException::withMessages([
                'backup' => 'The folder '.$source.' holds no readable file, so no backup was made.',
            ]);
        }

        $backup = WebsiteBackup::query()->create([
            'website_id' => $website->id,
            'user_id' => $actor?->getKey() ?? $website->user_id,
            'filename' => $filename,
            'size_bytes' => (int) (@filesize($path) ?: 0),
        ]);

        ActivityLog::record(
            'website.backup',
            'A backup of '.$website->domain.' was written ('.$files.' files).',
            $website,
            ['backup' => $backup->id],
            $actor?->email ?? 'panel',
        );

        return $backup;
    }

    public function restore(WebsiteBackup $backup): int
    {
        $path = $this->path($backup);

        if (! is_file($path)) {
            throw ValidationException::withMessages([
                'backup' => 'The archive file is not on this server any more.',
            ]);
        }

        $target = $this->source($backup->website);

        if (! is_dir($target) && ! @mkdir($target, 0755, true) && ! is_dir($target)) {
            throw ValidationException::withMessages([
                'backup' => 'The folder '.$target.' could not be created for the restore.',
            ]);
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages([
                'backup' => 'The archive could not be opened.',
            ]);
        }

        $zip->extractTo($target);
        $files = $zip->numFiles;
        $zip->close();

        ActivityLog::record(
            'website.restored',
            $files.' file(s) of '.$backup->website->domain.' were restored from backup #'.$backup->id.'.',
            $backup->website,
            ['backup' => $backup->id],
            $backup->user?->email ?? 'panel',
        );

        return $files;
    }

    public function delete(WebsiteBackup $backup): void
    {
        $path = $this->path($backup);

        if (is_file($path)) {
            @unlink($path);
        }

        $backup->delete();
    }

    public function path(WebsiteBackup $backup): string
    {
        return $this->directory($backup->website).'/'.$backup->filename;
    }

    public function directory(Website $website): string
    {
        return storage_path((string) config('panel.backups.directory', 'app/private/backups').'/'.$website->id);
    }

    public function source(Website $website): string
    {
        $root = trim((string) $website->document_root);

        if ($root !== '' && is_dir($root)) {
            return $root;
        }

        return storage_path('app/private/sites/'.$website->domain);
    }

    /**
     * @return int The number of files written.
     */
    private function addToArchive(string $source, string $path): int
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw ValidationException::withMessages([
                'backup' => 'The archive '.$path.' could not be created.',
            ]);
        }

        $files = 0;

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY,
            );

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->isLink()) {
                    continue;
                }

                $absolute = $file->getPathname();
                $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($source))), '/');

                if ($relative !== '' && $zip->addFile($absolute, $relative)) {
                    $files++;
                }
            }
        } catch (Throwable $exception) {
            $zip->close();

            throw ValidationException::withMessages([
                'backup' => 'The archive stopped early: '.$exception->getMessage(),
            ]);
        }

        $zip->close();

        return $files;
    }
}
