<?php

namespace App\Services;

use App\Models\DnsZone;
use Throwable;

/**
 * Asks a public resolver for the records of a domain and compares them with
 * the zone in the panel. When the panel cannot reach a resolver it says so.
 */
class DnsPropagation
{
    /**
     * @param  (callable(string, int): array<int, array<string, mixed>>|false)|null  $lookup
     * @return array{available: bool, message: string, missing: array<int, string>, records: array<string, array<int, string>>}
     */
    public function check(DnsZone $zone, ?callable $lookup = null): array
    {
        $lookup ??= fn (string $domain, int $type): array|false => @dns_get_record($domain, $type);

        $zone->loadMissing('records');
        $found = [];
        $missing = [];

        foreach (['A' => DNS_A, 'MX' => DNS_MX, 'TXT' => DNS_TXT] as $type => $flag) {
            try {
                $answer = $lookup($zone->domain, $flag);
            } catch (Throwable) {
                $answer = false;
            }

            if ($answer === false) {
                return [
                    'available' => false,
                    'message' => 'This server cannot reach a DNS resolver. Run the check on the host.',
                    'missing' => [],
                    'records' => [],
                ];
            }

            $found[$type] = $this->values($answer, $type);
        }

        foreach ($zone->records as $record) {
            if (! in_array($record->type, ['A', 'MX', 'TXT'], true)) {
                continue;
            }

            $expected = $record->type === 'MX' ? $record->content : $record->content;

            if (! in_array($expected, $found[$record->type] ?? [], true)) {
                $missing[] = $record->type.' '.$record->name.' -> '.$expected;
            }
        }

        return [
            'available' => true,
            'message' => $missing === []
                ? 'The public resolver already answers with every record of the zone.'
                : count($missing).' record(s) are not live yet. DNS can take up to 24 hours.',
            'missing' => array_values(array_unique($missing)),
            'records' => $found,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $answer
     * @return array<int, string>
     */
    private function values(array $answer, string $type): array
    {
        $values = [];

        foreach ($answer as $row) {
            $value = match ($type) {
                'A' => $row['ip'] ?? null,
                'MX' => isset($row['target']) ? rtrim((string) $row['target'], '.').'.' : null,
                'TXT' => $row['txt'] ?? ($row['entries'][0] ?? null),
                default => null,
            };

            if ($value !== null) {
                $values[] = $type === 'MX' ? rtrim((string) $value, '.') : (string) $value;
            }
        }

        return $values;
    }
}
