<?php

namespace App\Services;

use App\Models\DnsRecord;
use App\Models\DnsZone;

/**
 * Builds zone files from the database and hands them to BIND through the
 * helper. BIND checks each file with named-checkzone before it is installed.
 */
class DnsZones
{
    public const TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS'];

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

        $this->sync($zone);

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
            'TXT' => $this->quoteTxt($record->content),
            default => $record->content,
        };

        $priority = $record->type === 'MX' ? (string) ($record->priority ?? 10).' ' : '';

        return $record->owner().' '.($record->ttl ?: 3600).' IN '.$record->type.' '.$priority.$target;
    }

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
