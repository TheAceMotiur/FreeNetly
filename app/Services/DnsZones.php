<?php

namespace App\Services;

use App\Models\DnsRecord;
use App\Models\DnsZone;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Builds zone files from the database and hands them to BIND through the
 * helper. BIND checks each file with named-checkzone before it is installed.
 */
class DnsZones
{
    public const TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'CAA', 'SRV'];

    public const CUSTOMER_TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'CAA', 'SRV'];

    public const NAME_REGEX = '/^(@|\*|[a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9])?(\.[a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9])?)*)$/';

    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * Make a zone for a new website, unless one exists already.
     */
    public function createIfMissing(string $domain, ?string $ip = null): DnsZone
    {
        $zone = DnsZone::where('domain', $domain)->first();

        if ($zone !== null) {
            return $zone;
        }

        return $this->create($domain, $ip ?? $this->serverIp());
    }

    /**
     * The address new zones point to. install.sh writes it to PANEL_DNS_IP.
     */
    public function serverIp(): string
    {
        $ip = (string) config('panel.dns_ip');

        if ($ip !== '') {
            return $ip;
        }

        return (string) (request()->server('SERVER_ADDR') ?: '127.0.0.1');
    }

    public function create(string $domain, string $ip): DnsZone
    {
        $zone = DnsZone::create(['domain' => $domain, 'ip' => $ip]);

        foreach (['ns1', 'ns2'] as $nameserver) {
            $zone->records()->create([
                'name' => $nameserver,
                'type' => 'A',
                'content' => $ip,
                'ttl' => 3600,
            ]);
        }

        foreach (['@', 'www'] as $name) {
            $zone->records()->create([
                'name' => $name,
                'type' => 'A',
                'content' => $ip,
                'ttl' => 3600,
            ]);
        }

        try {
            $this->sync($zone);
        } catch (RuntimeException $exception) {
            $zone->delete();

            throw $exception;
        }

        return $zone;
    }

    /**
     * Write the whole zone again. A new serial tells other servers about it.
     */
    public function sync(DnsZone $zone): void
    {
        // A SOA serial is a 32-bit number, so a Unix time is the safe choice.
        $zone->serial = max((int) $zone->serial + 1, now()->timestamp);
        $zone->save();

        $this->helper->runInput($this->render($zone), 'dns:zone:sync', $zone->domain);
    }

    public function destroy(DnsZone $zone): void
    {
        $this->helper->run('dns:zone:delete', $zone->domain);
        $zone->delete();
    }

    public function render(DnsZone $zone): string
    {
        $origin = $zone->domain.'.';
        $lines = [
            '$TTL 3600',
            '@ IN SOA ns1.'.$origin.' hostmaster.'.$origin.' (',
            '    '.$zone->serial,
            '    3600',
            '    600',
            '    1209600',
            '    3600 )',
        ];

        foreach ($zone->nameservers() as $nameserver) {
            $lines[] = '@ IN NS '.$nameserver.'.';
        }

        $lines[] = '';

        foreach ($zone->records()->get() as $record) {
            $lines[] = $this->recordLine($record);
        }

        return implode("\n", $lines)."\n";
    }

    private function recordLine(DnsRecord $record): string
    {
        $target = match ($record->type) {
            'CNAME', 'NS', 'MX' => $record->target(),
            'SRV' => $this->srvTarget($record),
            'TXT' => $this->quoteTxt($record->content),
            default => $record->content,
        };

        $priority = in_array($record->type, ['MX', 'SRV'], true)
            ? (string) ($record->priority ?? 10).' '
            : '';

        return $record->owner().' '.($record->ttl ?: 3600).' IN '.$record->type.' '.$priority.$target;
    }

    /**
     * An SRV record stores "weight port target" in content.
     */
    private function srvTarget(DnsRecord $record): string
    {
        $parts = preg_split('/\s+/', trim((string) $record->content)) ?: [];

        if (count($parts) !== 3) {
            return (string) $record->content;
        }

        $parts[2] = str_ends_with($parts[2], '.') ? $parts[2] : $parts[2].'.';

        return implode(' ', $parts);
    }

    /**
     * A customer may set data records, but not nameserver records or the
     * glue A records of ns1 and ns2. Those stay with the server admin.
     */
    public static function customerMaySet(string $type, string $name): bool
    {
        if (! in_array($type, self::CUSTOMER_TYPES, true)) {
            return false;
        }

        return ! (in_array($type, ['A', 'AAAA'], true)
            && in_array(strtolower(trim($name)), ['ns1', 'ns2'], true));
    }

    /**
     * A customer may change or remove a record only when the record type and
     * name are open to a customer.
     */
    public static function customerMayChange(DnsRecord $record): bool
    {
        return self::customerMaySet((string) $record->type, (string) $record->name);
    }

    /**
     * Records that cannot sit next to each other at the same name. A CNAME
     * owns its name alone, and one name has only one CNAME.
     *
     * @param  iterable<int, DnsRecord>  $records
     */
    public static function conflict(iterable $records, string $type, string $name, ?int $ignoreId = null): ?string
    {
        $type = strtoupper($type);
        $name = strtolower(trim($name));
        $same = [];

        foreach ($records as $record) {
            if ($ignoreId !== null && (int) $record->id === $ignoreId) {
                continue;
            }

            if (strtolower((string) $record->name) === $name) {
                $same[] = $record;
            }
        }

        if ($same === []) {
            return null;
        }

        if ($type === 'CNAME') {
            return 'A CNAME record needs the name '.$name.' for itself. Remove the other records with this name first.';
        }

        foreach ($same as $record) {
            if (strtoupper((string) $record->type) === 'CNAME') {
                return 'The name '.$name.' already has a CNAME record. Remove it before you add another record.';
            }
        }

        return null;
    }

    /**
     * A note when an address record joins other address records of the same
     * name. This is valid DNS, but the visitor goes to one of the addresses.
     *
     * @param  iterable<int, DnsRecord>  $records
     */
    public static function addressWarning(iterable $records, string $type, string $name, string $content, ?int $ignoreId = null): ?string
    {
        if (! in_array($type, ['A', 'AAAA'], true)) {
            return null;
        }

        $name = strtolower(trim($name));
        $count = 1;

        foreach ($records as $record) {
            if ($ignoreId !== null && (int) $record->id === $ignoreId) {
                continue;
            }

            if (strtolower((string) $record->name) === $name
                && strtoupper((string) $record->type) === $type
                && trim((string) $record->content) !== $content) {
                $count++;
            }
        }

        if ($count < 2) {
            return null;
        }

        return 'Note: '.$name.' now has '.$count.' '.$type.' records. Browsers use one of the addresses.';
    }

    /**
     * Check the value for a record type before it goes into the zone file.
     *
     * @throws ValidationException
     */
    public static function content(string $type, string $content): string
    {
        $valid = match ($type) {
            'A' => filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false,
            'AAAA' => filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false,
            'CNAME', 'MX', 'NS' => preg_match(DnsZone::DOMAIN_REGEX, strtolower($content)) === 1,
            'TXT' => preg_match('/[^\x20-\x7E]/', $content) === 0,
            'CAA' => preg_match('/^(0|128) (issue|issuewild|iodef) "[^"]+"$/', $content) === 1,
            'SRV' => self::validSrv($content),
            default => false,
        };

        $expected = match ($type) {
            'A' => 'an IPv4 address, for example 203.0.113.10',
            'AAAA' => 'an IPv6 address',
            'CNAME', 'MX', 'NS' => 'a host name, for example mail.example.com',
            'TXT' => 'printable text of up to 255 characters',
            'CAA' => 'a value like 0 issue "letsencrypt.org"',
            'SRV' => 'a value like 5 443 target.example.com (weight, port and target)',
            default => 'a value',
        };

        if (! $valid || ($type === 'TXT' && $content === '')) {
            throw ValidationException::withMessages([
                'content' => 'The content of a '.$type.' record must be '.$expected.'.',
            ]);
        }

        return $content;
    }

    /**
     * True when content holds a valid SRV weight, port and target.
     */
    private static function validSrv(string $content): bool
    {
        $parts = preg_split('/\s+/', trim($content)) ?: [];

        if (count($parts) !== 3) {
            return false;
        }

        if (! ctype_digit($parts[0]) || ! ctype_digit($parts[1])) {
            return false;
        }

        if ((int) $parts[0] > 65535 || (int) $parts[1] > 65535) {
            return false;
        }

        return preg_match(DnsZone::DOMAIN_REGEX, strtolower(rtrim($parts[2], '.'))) === 1;
    }

    /**
     * Read records from a zone file or a list: one record per line.
     * SOA and NS lines are skipped because the panel writes its own.
     *
     * @return array{records: list<array{name: string, type: string, content: string, ttl: int, priority: ?int}>, errors: list<int>}
     */
    public function parseImport(string $text): array
    {
        $records = [];
        $errors = [];

        foreach (preg_split('/\R/', $text) ?: [] as $number => $line) {
            $line = trim(preg_replace('/\s*;.*$/', '', $line) ?? '');

            if ($line === '' || str_starts_with($line, '$') || str_starts_with($line, '(')) {
                continue;
            }

            // Join a line split by parentheses, for example a long TXT record.
            $line = str_replace(['(', ')'], ' ', $line);
            $line = trim(preg_replace('/\s+/', ' ', $line) ?? '');
            $parts = explode(' ', $line);

            if (count($parts) < 3) {
                $errors[] = $number + 1;

                continue;
            }

            $name = strtolower(trim(array_shift($parts)));
            $ttl = 3600;

            if (isset($parts[0]) && ctype_digit($parts[0])) {
                $ttl = min(86400, max(60, (int) array_shift($parts)));
            }

            if (isset($parts[0]) && in_array(strtoupper($parts[0]), ['IN', 'CH', 'HS'], true)) {
                array_shift($parts);
            }

            $type = strtoupper(trim((string) array_shift($parts)));

            if ($type === 'SOA' || $type === 'NS') {
                continue;
            }

            if (! in_array($type, self::TYPES, true)) {
                $errors[] = $number + 1;

                continue;
            }

            $rest = implode(' ', $parts);
            $priority = null;

            if (in_array($type, ['MX', 'SRV'], true)) {
                if (preg_match('/^(\d+)\s+(.+)$/', $rest, $match) !== 1) {
                    $errors[] = $number + 1;

                    continue;
                }
                $priority = (int) $match[1];
                $rest = trim($match[2]);
            }

            if ($type === 'TXT') {
                $rest = trim($rest, '"');
                $rest = str_replace('" "', '', $rest);
            }

            // A host name can be relative in a zone file. Make it absolute.
            if (in_array($type, ['CNAME', 'MX', 'NS', 'SRV'], true)) {
                if ($type === 'SRV') {
                    $bits = preg_split('/\s+/', $rest) ?: [];
                    $target = (string) end($bits);
                    if ($target !== '' && $target !== '.' && ! str_contains($target, '.')) {
                        $bits[count($bits) - 1] = $target.'.'.$this->zoneForImport;
                        $rest = implode(' ', $bits);
                    }
                } elseif ($rest !== '' && $rest !== '.' && ! str_contains($rest, '.')) {
                    $rest .= '.'.$this->zoneForImport;
                }
            }

            try {
                $content = self::content($type, $rest);
            } catch (ValidationException) {
                $errors[] = $number + 1;

                continue;
            }

            if (preg_match(self::NAME_REGEX, $name) !== 1) {
                $errors[] = $number + 1;

                continue;
            }

            $records[] = [
                'name' => $name,
                'type' => $type,
                'content' => $content,
                'ttl' => $ttl,
                'priority' => $priority ?? ($type === 'MX' ? 10 : null),
            ];
        }

        return ['records' => $records, 'errors' => $errors];
    }

    /** The zone name used to turn relative names in an import into full names. */
    public string $zoneForImport = '';

    /**
     * DNS text is split into pieces of 255 characters. A DKIM key is longer
     * than that, and BIND joins the pieces again.
     */
    private function quoteTxt(string $content): string
    {
        $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $content);
        $pieces = str_split($escaped, 255);

        return implode(' ', array_map(fn (string $piece) => '"'.$piece.'"', $pieces));
    }
}
