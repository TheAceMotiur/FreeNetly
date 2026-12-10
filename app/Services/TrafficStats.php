<?php

namespace App\Services;

use App\Models\Website;

/**
 * Reads the access log of one site and counts the busiest pages, the answer
 * codes and the addresses that sent visitors. A missing log gives an empty
 * answer, not a made-up one.
 */
class TrafficStats
{
    private const TOP = 10;

    /**
     * @return array{
     *     available: bool,
     *     hits: int,
     *     bytes: int,
     *     unique: int,
     *     topPages: array<int, array{path: string, hits: int}>,
     *     statuses: array<string, int>,
     *     referrers: array<int, array{host: string, hits: int}>
     * }
     */
    public function forWebsite(Website $website): array
    {
        $path = $this->path($website);

        if ($path === null) {
            return $this->empty();
        }

        $hits = 0;
        $bytes = 0;
        $pages = [];
        $statuses = [];
        $referrers = [];
        $addresses = [];

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return $this->empty();
        }

        while (($line = fgets($handle)) !== false) {
            if (preg_match('/^(\S+) \S+ \S+ \[[^\]]*\] "(\S+) (\S+)[^"]*" (\d{3}) (\S+)(?: "([^"]*)")?/', $line, $match) !== 1) {
                continue;
            }

            $hits++;
            $addresses[$match[1]] = true;

            if ($match[5] !== '-') {
                $bytes += (int) $match[5];
            }

            $pages[$match[3]] = ($pages[$match[3]] ?? 0) + 1;
            $class = substr($match[4], 0, 1).'xx';
            $statuses[$class] = ($statuses[$class] ?? 0) + 1;

            $host = $this->referrerHost($match[6] ?? '', $website->domain);

            if ($host !== null) {
                $referrers[$host] = ($referrers[$host] ?? 0) + 1;
            }
        }

        fclose($handle);

        return [
            'available' => true,
            'hits' => $hits,
            'bytes' => $bytes,
            'unique' => count($addresses),
            'topPages' => $this->top($pages, 'path'),
            'statuses' => $statuses,
            'referrers' => $this->top($referrers, 'host'),
        ];
    }

    private function path(Website $website): ?string
    {
        $directory = rtrim((string) config('panel.usage.access_logs', '/var/log/apache2'), '/');

        foreach ([$website->domain.'.access.log', $website->domain.'.log'] as $candidate) {
            $path = $directory.'/'.$candidate;

            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<int, array<string, mixed>>
     */
    private function top(array $counts, string $key): array
    {
        arsort($counts);

        $rows = [];

        foreach (array_slice($counts, 0, self::TOP, true) as $name => $hits) {
            $rows[] = [$key => $name, 'hits' => $hits];
        }

        return $rows;
    }

    private function referrerHost(string $referrer, string $domain): ?string
    {
        if ($referrer === '' || $referrer === '-') {
            return null;
        }

        $host = (string) parse_url($referrer, PHP_URL_HOST);

        if ($host === '' || $host === $domain || $host === 'www.'.$domain) {
            return null;
        }

        return $host;
    }

    /**
     * @return array{
     *     available: bool,
     *     hits: int,
     *     bytes: int,
     *     unique: int,
     *     topPages: array<int, array{path: string, hits: int}>,
     *     statuses: array<string, int>,
     *     referrers: array<int, array{host: string, hits: int}>
     * }
     */
    private function empty(): array
    {
        return [
            'available' => false,
            'hits' => 0,
            'bytes' => 0,
            'unique' => 0,
            'topPages' => [],
            'statuses' => [],
            'referrers' => [],
        ];
    }
}
