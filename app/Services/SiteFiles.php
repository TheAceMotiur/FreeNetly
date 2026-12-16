<?php

namespace App\Services;

/**
 * File manager for one website. Every action goes through the root helper,
 * because the panel runs as www-data and the files belong to the site user.
 */
class SiteFiles
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @return list<array{name: string, is_dir: bool, is_link: bool, size: int, modified: int}>
     */
    public function list(string $domain, string $path = ''): array
    {
        return $this->parse($this->helper->run('file:list', $domain, $path));
    }

    /**
     * @return list<array{name: string, is_dir: bool, is_link: bool, size: int, modified: int}>
     */
    private function parse(string $output, bool $useRelativeName = false): array
    {
        $items = [];

        foreach (preg_split('/\r?\n/', trim($output)) ?: [] as $line) {
            if ($line === '') {
                continue;
            }

            $parts = explode("\t", $line, 4);

            if (count($parts) < 4) {
                continue;
            }

            [$type, $size, $modified, $name] = $parts;

            if ($name === '.' || $name === '..') {
                continue;
            }

            $items[] = [
                'name' => $name,
                'is_dir' => $type === 'd',
                'is_link' => $type === 'l',
                'size' => (int) $size,
                'modified' => (int) floor((float) $modified),
                'relative' => $useRelativeName,
            ];
        }

        usort($items, function (array $a, array $b): int {
            if ($a['is_dir'] !== $b['is_dir']) {
                return $a['is_dir'] ? -1 : 1;
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return array_slice($items, 0, 500);
    }

    public function read(string $domain, string $path): string
    {
        return $this->helper->runRaw('file:read', $domain, $path);
    }

    public function download(string $domain, string $path): string
    {
        return $this->helper->runRaw('file:download', $domain, $path);
    }

    public function copy(string $domain, string $from, string $to): void
    {
        $this->helper->run('file:copy', $domain, $from, $to);
    }

    public function archive(string $domain, string $path, string $name): void
    {
        $this->helper->run('file:zip', $domain, $path, $name);
    }

    /**
     * Put several items of one folder into one zip archive.
     *
     * @param  list<string>  $paths
     */
    public function archiveMany(string $domain, string $folder, array $paths, string $name): void
    {
        $this->helper->run('file:zipmany', $domain, $folder, $name, ...array_values($paths));
    }

    public function extract(string $domain, string $archive, string $folder): void
    {
        $this->helper->run('file:unzip', $domain, $archive, $folder);
    }

    public function chmod(string $domain, string $path, string $mode): void
    {
        $this->helper->run('file:chmod', $domain, $path, $mode);
    }

    /**
     * @return list<array{name: string, is_dir: bool, is_link: bool, size: int, modified: int}>
     */
    public function search(string $domain, string $query): array
    {
        $output = $this->helper->run('file:search', $domain, $query);

        return $this->parse($output, true);
    }

    /**
     * Find files that hold a text. The helper returns path, line and snippet.
     *
     * @return list<array{name: string, path: string, line: int, snippet: string}>
     */
    public function searchContent(string $domain, string $query): array
    {
        $output = $this->helper->run('file:grep', $domain, $query);
        $items = [];

        foreach (preg_split('/\r?\n/', trim($output)) ?: [] as $line) {
            if ($line === '') {
                continue;
            }

            $parts = explode("\t", $line, 3);

            if (count($parts) < 3 || $parts[0] === '') {
                continue;
            }

            $items[] = [
                'name' => $parts[0],
                'path' => $parts[0],
                'line' => max(1, (int) $parts[1]),
                'snippet' => rtrim($parts[2], "\r"),
            ];
        }

        return $items;
    }

    /**
     * Write a file. The helper refuses an existing file when $overwrite is
     * false, so the panel cannot replace a file by accident.
     */
    public function write(string $domain, string $path, string $contents, bool $overwrite = true): void
    {
        $this->helper->runInput($contents, 'file:write', $domain, $path, $overwrite ? 'yes' : 'no');
    }

    public function makeFolder(string $domain, string $path): void
    {
        $this->helper->run('file:mkdir', $domain, $path);
    }

    public function delete(string $domain, string $path): void
    {
        $this->helper->run('file:delete', $domain, $path);
    }

    public function rename(string $domain, string $from, string $to): void
    {
        $this->helper->run('file:rename', $domain, $from, $to);
    }
}
