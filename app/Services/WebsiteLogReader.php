<?php

namespace App\Services;

use App\Models\Website;

/**
 * Shows the last lines of a site log. The panel reads the web server log when
 * it can, and the panel copy under storage/logs/sites otherwise.
 */
final class WebsiteLogReader
{
    private const MAX_BYTES = 131072;

    /**
     * @return array{available: bool, path: string|null, lines: array<int, string>, directory: string}
     */
    public function tail(Website $website, int $lines = 200): array
    {
        $directory = rtrim((string) config('panel.logs.directory'), '/');

        $candidates = [
            $directory.'/'.$website->domain.'.error.log',
            $directory.'/'.$website->domain.'.access.log',
            storage_path('logs/sites/'.$website->domain.'.log'),
        ];

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return [
                    'available' => true,
                    'path' => $path,
                    'lines' => $this->readTail($path, $lines),
                    'directory' => $directory,
                ];
            }
        }

        return [
            'available' => false,
            'path' => null,
            'lines' => [],
            'directory' => $directory,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function readTail(string $path, int $lines): array
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return [];
        }

        $size = filesize($path) ?: 0;
        $offset = max(0, $size - self::MAX_BYTES);

        fseek($handle, $offset);
        $contents = (string) stream_get_contents($handle);
        fclose($handle);

        $rows = preg_split('/\r\n|\r|\n/', $contents) ?: [];
        $rows = array_values(array_filter($rows, static fn (string $row): bool => trim($row) !== ''));

        return array_slice($rows, -max(1, $lines));
    }
}
