<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use PharData;
use Throwable;

/**
 * Reads the table of contents of a cPanel full backup. The panel can then say
 * what the archive holds before it copies anything.
 */
class CpanelArchive
{
    /**
     * @return array{available: bool, message: string, domains: array<int, string>, databases: array<int, string>, mailboxes: int, files: int}
     */
    public function inspect(string $path): array
    {
        $empty = ['available' => false, 'message' => '', 'domains' => [], 'databases' => [], 'mailboxes' => 0, 'files' => 0];

        if (! is_file($path)) {
            return [...$empty, 'message' => 'The archive is not on this server.'];
        }

        try {
            $archive = new PharData($path);
        } catch (Throwable $exception) {
            return [...$empty, 'message' => 'The archive cannot be read: '.$exception->getMessage()];
        }

        $domains = [];
        $databases = [];
        $mailboxes = 0;
        $files = 0;

        foreach (new \RecursiveIteratorIterator($archive) as $entry) {
            $name = str_replace('\\', '/', (string) $entry->getPathname());
            $files++;

            if (preg_match('#(?:^|/)(?:homedir/)?mail/([^/]+)/#', '/'.$name, $match) === 1) {
                $mailboxes++;
            }

            if (preg_match('#(?:^|/)mysql/([^/]+)\.sql$#', '/'.$name, $match) === 1) {
                $databases[] = $match[1];
            }

            foreach (['domains/', 'cp/', 'homedir/public_html/'] as $marker) {
                $position = strpos('/'.$name, '/'.$marker);

                if ($position === false) {
                    continue;
                }

                $rest = substr('/'.$name, $position + strlen('/'.$marker));

                if (preg_match('#^([a-z0-9.-]+\.[a-z]{2,})/#i', $rest, $match) === 1) {
                    $domains[] = strtolower($match[1]);
                }
            }
        }

        $domains = array_values(array_unique($domains));
        $databases = array_values(array_unique($databases));

        return [
            'available' => true,
            'message' => count($domains).' site(s), '.count($databases).' database dump(s), '.$mailboxes.' mail file(s).',
            'domains' => $domains,
            'databases' => $databases,
            'mailboxes' => $mailboxes,
            'files' => $files,
        ];
    }

    /**
     * Copy the archive contents into a folder so the importer can walk it.
     */
    public function extract(string $path, string $into): int
    {
        $manifest = $this->inspect($path);

        if (! $manifest['available']) {
            throw ValidationException::withMessages(['archive' => $manifest['message']]);
        }

        if (! is_dir($into)) {
            mkdir($into, 0750, true);
        }

        $archive = new PharData($path);
        $archive->extractTo($into, null, true);

        return $manifest['files'];
    }
}
