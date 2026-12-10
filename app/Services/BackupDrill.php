<?php

namespace App\Services;

use App\Models\WebsiteBackup;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;
use ZipArchive;

/**
 * Restores the newest backup of each site into a temporary folder and counts
 * what came out. An archive that opens but holds nothing is a failed drill,
 * so a broken backup is found before the day it is needed.
 */
final class BackupDrill
{
    public function __construct(
        private readonly WebsiteBackupService $backups,
        private readonly PanelEvents $events,
        private readonly ScheduleAlerts $alerts,
    ) {}

    /**
     * @return array{checked: int, failed: int, lines: array<int, string>}
     */
    public function run(int $limit = 25): array
    {
        $ids = WebsiteBackup::query()
            ->selectRaw('MAX(id) as id')
            ->groupBy('website_id')
            ->pluck('id');

        $rows = WebsiteBackup::query()
            ->whereIn('id', $ids)
            ->with('website:id,domain,user_id')
            ->limit($limit)
            ->get();

        $lines = [];
        $failed = 0;

        foreach ($rows as $backup) {
            $result = $this->check($backup);

            $backup->forceFill([
                'files' => $result['files'],
                'checked_at' => now(),
                'check_status' => $result['ok'] ? 'ok' : 'failed',
                'check_result' => $result['message'],
            ])->save();

            if (! $result['ok']) {
                $failed++;
                $lines[] = ($backup->website?->domain ?? 'A site').' backup #'.$backup->id.': '.$result['message'];
            }
        }

        $this->events->record(
            'backup-drill',
            $failed === 0 ? 'ok' : 'failed',
            $lines === []
                ? $rows->count().' backup(s) were restored and checked.'
                : implode(' ', $lines),
            ['checked' => $rows->count(), 'failed' => $failed],
        );

        if ($lines !== []) {
            $this->alerts->raise('backup-drill', $lines);
        }

        return ['checked' => $rows->count(), 'failed' => $failed, 'lines' => $lines];
    }

    /**
     * @return array{ok: bool, files: int, message: string}
     */
    public function check(WebsiteBackup $backup): array
    {
        $path = $this->backups->path($backup);

        if (! is_file($path)) {
            return ['ok' => false, 'files' => 0, 'message' => 'The archive file is not on this server.'];
        }

        if (! class_exists(ZipArchive::class)) {
            return ['ok' => false, 'files' => 0, 'message' => 'The PHP zip extension is not loaded.'];
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return ['ok' => false, 'files' => 0, 'message' => 'The archive could not be opened.'];
        }

        $bytes = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);

            if (! is_array($stat) || str_ends_with((string) $stat['name'], '/')) {
                continue;
            }

            $bytes += (int) $stat['size'];
        }

        $target = $this->directory().'/'.$backup->id;
        $this->remove($target);

        if (! is_dir($target) && ! @mkdir($target, 0750, true) && ! is_dir($target)) {
            $zip->close();

            return ['ok' => false, 'files' => 0, 'message' => 'A folder for the test restore could not be made.'];
        }

        $extracted = $zip->extractTo($target);
        $zip->close();
        $written = $this->count($target);
        $this->remove($target);

        if ($extracted !== true || $written === 0) {
            return ['ok' => false, 'files' => 0, 'message' => 'The archive opened but no file came out.'];
        }

        if ($bytes === 0) {
            return ['ok' => false, 'files' => $written, 'message' => 'The archive holds no bytes.'];
        }

        return ['ok' => true, 'files' => $written, 'message' => $written.' file(s) were restored from the archive.'];
    }

    public function directory(): string
    {
        return storage_path((string) config('panel.backups.drill_directory', 'app/private/backups/drill'));
    }

    private function count(string $directory): int
    {
        if (! is_dir($directory)) {
            return 0;
        }

        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $count++;
            }
        }

        return $count;
    }

    private function remove(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            /** @var SplFileInfo $item */
            foreach ($iterator as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }

            @rmdir($directory);
        } catch (Throwable) {
            // A leftover folder is harmless; the next drill writes over it.
        }
    }
}
