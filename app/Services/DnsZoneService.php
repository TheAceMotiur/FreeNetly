<?php

namespace App\Services;

use App\Models\DnsRecord;
use App\Models\DnsZone;
use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;

/**
 * A DNS zone per website, with the records a hosting account needs.
 * The zone file is written in storage now; one host task copies it to BIND.
 */
class DnsZoneService
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly ZoneImporter $importer,
    ) {}

    /**
     * Read a BIND zone file into this zone and write it out again.
     */
    public function import(DnsZone $zone, string $text): int
    {
        $count = $this->importer->parse($text, $zone);

        if ($count > 0) {
            $this->write($zone);
        }

        return $count;
    }

    /**
     * Sign the zone with DNSSEC keys on the host.
     */
    public function sign(DnsZone $zone): HostTask
    {
        $zone->update(['dnssec' => true]);
        $directory = rtrim((string) config('panel.dns.directory'), '/');

        return $this->tasks->queue(
            $zone->website?->user,
            'dns',
            'Sign the DNS zone of '.$zone->domain.' with DNSSEC',
            'cd '.escapeshellarg($directory)
                .' && dnssec-keygen -a ECDSAP256SHA256 -n ZONE '.escapeshellarg($zone->domain)
                .' && '.config('panel.dns.sign', 'dnssec-signzone').' -o '.escapeshellarg($zone->domain)
                .' '.escapeshellarg($zone->domain.'.zone')
                .' && '.config('panel.dns.reload', 'rndc reload'),
            $zone->website,
        );
    }

    public function ensure(Website $website): DnsZone
    {
        $zone = DnsZone::query()->firstOrCreate(
            ['website_id' => $website->id],
            [
                'domain' => $website->domain,
                'nameserver1' => $this->nameservers($website)[0],
                'nameserver2' => $this->nameservers($website)[1],
            ],
        );

        if ($zone->wasRecentlyCreated) {
            $this->createDefaults($zone);
        }

        return $zone->load('records');
    }

    public function createDefaults(DnsZone $zone): void
    {
        $ip = $this->serverIp();

        $this->record($zone, ['name' => '@', 'type' => 'A', 'content' => $ip, 'ttl' => 3600]);
        $this->record($zone, ['name' => 'www', 'type' => 'CNAME', 'content' => $zone->domain, 'ttl' => 3600]);
        $this->record($zone, ['name' => 'mail', 'type' => 'A', 'content' => $ip, 'ttl' => 3600]);
        $this->record($zone, ['name' => '@', 'type' => 'MX', 'content' => 'mail.'.$zone->domain, 'ttl' => 3600, 'priority' => 10]);
        $this->record($zone, ['name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 a mx ~all', 'ttl' => 3600]);
        $this->record($zone, ['name' => '_dmarc', 'type' => 'TXT', 'content' => 'v=DMARC1; p=none', 'ttl' => 3600]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function record(DnsZone $zone, array $data): DnsRecord
    {
        return $zone->records()->create([
            'name' => trim((string) ($data['name'] ?? '@')) ?: '@',
            'type' => strtoupper((string) ($data['type'] ?? 'A')),
            'content' => trim((string) ($data['content'] ?? '')),
            'ttl' => max(60, min(86400, (int) ($data['ttl'] ?? 3600))),
            'priority' => isset($data['priority']) && $data['priority'] !== '' ? (int) $data['priority'] : null,
        ]);
    }

    public function render(DnsZone $zone): string
    {
        $zone->loadMissing('records');

        $lines = [
            '; Zone file for '.$zone->domain,
            '; Written by FreeNetly. Change it in the panel, not on disk.',
            '$TTL 3600',
            '@ IN SOA '.$zone->nameserver1.'. hostmaster.'.$zone->domain.'. (',
            '    '.now()->format('Ymd').'01 ; serial',
            '    7200 ; refresh',
            '    3600 ; retry',
            '    1209600 ; expire',
            '    3600 ) ; minimum',
            '@ IN NS '.$zone->nameserver1.'.',
            '@ IN NS '.$zone->nameserver2.'.',
        ];

        foreach ($zone->records as $record) {
            if (! in_array($record->type, DnsRecord::TYPES, true)) {
                continue;
            }

            $name = $record->name === '' ? '@' : $record->name;
            $content = $record->type === 'TXT' ? $this->quoteTxt($record->content) : $record->content;
            $priority = $record->priority === null ? '' : $record->priority.' ';

            $lines[] = sprintf('%s %s IN %s %s%s', $name, $record->ttl, $record->type, $priority, $content);
        }

        return implode("\n", $lines)."\n";
    }

    public function path(DnsZone $zone): string
    {
        $directory = storage_path((string) config('panel.dns.zone_file', 'app/private/dns'));

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        return $directory.'/'.$zone->domain.'.zone';
    }

    public function write(DnsZone $zone): string
    {
        $path = $this->path($zone);
        file_put_contents($path, $this->render($zone));

        return $path;
    }

    public function apply(DnsZone $zone): HostTask
    {
        $local = $this->write($zone);
        $remote = rtrim((string) config('panel.dns.directory'), '/').'/'.$zone->domain.'.zone';
        $namedConf = storage_path((string) config('panel.dns.zone_file', 'app/private/dns').'/'.$zone->domain.'.named.conf');
        file_put_contents($namedConf, $this->namedConf($zone));
        $namedConfTarget = (string) config('panel.dns.named_conf', '/etc/bind/named.conf.local');

        return $this->tasks->queue(
            $zone->website?->user,
            'dns',
            'Write and reload the DNS zone for '.$zone->domain,
            'install -m 644 '.escapeshellarg($local).' '.escapeshellarg($remote)
                .' && install -m 644 '.escapeshellarg($namedConf).' '.escapeshellarg($namedConfTarget)
                .' && '.config('panel.dns.reload', 'rndc reload'),
            $zone->website,
        );
    }

    /**
     * The zone block, with the secondary servers when they are set.
     */
    public function namedConf(DnsZone $zone): string
    {
        $secondaries = array_values((array) config('panel.dns.secondaries', []));
        $lines = [
            'zone "'.$zone->domain.'" {',
            '    type master;',
            '    file "'.rtrim((string) config('panel.dns.directory'), '/').'/'.$zone->domain.'.zone";',
        ];

        if ($secondaries !== []) {
            $list = implode('; ', $secondaries).';';
            $lines[] = '    allow-transfer { '.$list.' };';
            $lines[] = '    also-notify { '.$list.' };';
        }

        $lines[] = '};';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function nameservers(Website $website): array
    {
        $parent = $website->user?->parent;

        if ($parent instanceof User && $parent->ns1 !== null && $parent->ns2 !== null) {
            return [$parent->ns1, $parent->ns2];
        }

        $host = gethostname() ?: 'localhost';

        return ['ns1.'.$host, 'ns2.'.$host];
    }

    public function serverIp(): string
    {
        $host = gethostname() ?: '';

        if ($host !== '') {
            $ip = gethostbyname($host);

            if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                return $ip;
            }
        }

        return '127.0.0.1';
    }

    private function quoteTxt(string $content): string
    {
        $chunks = str_split($content, 255);

        return implode(' ', array_map(static fn (string $chunk): string => '"'.$chunk.'"', $chunks));
    }
}
