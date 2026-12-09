<?php

namespace App\Services;

use App\Models\DnsRecord;
use App\Models\DnsZone;

/**
 * Reads a BIND zone file and writes its records into the panel.
 */
class ZoneImporter
{
    public function parse(string $text, DnsZone $zone): int
    {
        $count = 0;
        $origin = $zone->domain;

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = trim(preg_replace('/;.*$/', '', $line) ?? '');

            if ($line === '' || str_starts_with($line, '(') || str_starts_with($line, ')')) {
                continue;
            }

            if (preg_match('/^\$ORIGIN\s+(\S+)\.?$/i', $line, $match) === 1) {
                $origin = strtolower($match[1]);

                continue;
            }

            if (str_starts_with($line, '$')) {
                continue;
            }

            if (preg_match('/^(\S+)\s+(?:(\d+)\s+)?(?:IN\s+)?([A-Z]+)\s+(.+)$/i', $line, $match) !== 1) {
                continue;
            }

            $type = strtoupper($match[3]);

            if (! in_array($type, DnsRecord::TYPES, true)) {
                continue;
            }

            $name = $match[1] === '@' ? '@' : preg_replace('/\.'.preg_quote($origin, '/').'$/', '', strtolower($match[1])) ?? $match[1];
            $content = trim($match[4]);
            $priority = null;

            if ($type === 'MX' && preg_match('/^(\d+)\s+(.+)$/', $content, $mx) === 1) {
                $priority = (int) $mx[1];
                $content = rtrim($mx[2], '.');
            }

            if ($type === 'TXT') {
                $content = trim($content, '"');
            }

            if ($type === 'CNAME' || $type === 'NS') {
                $content = rtrim($content, '.');
            }

            $zone->records()->create([
                'name' => $name,
                'type' => $type,
                'content' => $content,
                'ttl' => isset($match[2]) && $match[2] !== '' ? (int) $match[2] : 3600,
                'priority' => $priority,
            ]);

            $count++;
        }

        return $count;
    }
}
