<?php

namespace App\Services;

use App\Models\DnsZone;
use App\Models\HostTask;
use Illuminate\Validation\ValidationException;

/**
 * Zone templates, AXFR allow list, PTR help and a DKIM key rollover.
 */
class DnsExtras
{
    public function __construct(
        private readonly DnsZoneService $dns,
        private readonly MailProvisioner $mail,
    ) {}

    public function applyTemplate(DnsZone $zone, string $template): int
    {
        $domain = $zone->domain;
        $has = fn (string $name, string $type): bool => $zone->records()->where('name', $name)->where('type', $type)->exists();

        $lines = [];

        if (! $has('@', 'A')) {
            $lines[] = '@ 3600 IN A 203.0.113.10';
        }

        if (! $has('www', 'CNAME')) {
            $lines[] = 'www 3600 IN CNAME '.$domain.'.';
        }

        if ($template === 'mail') {
            if (! $has('@', 'MX')) {
                $lines[] = '@ 3600 IN MX 10 mail.'.$domain.'.';
            }

            $lines[] = 'mail 3600 IN A 203.0.113.10';
            $lines[] = 'autodiscover 3600 IN CNAME mail.'.$domain.'.';
            $lines[] = 'autoconfig 3600 IN CNAME mail.'.$domain.'.';
        }

        if ($template === 'wordpress') {
            $lines[] = 'wp 3600 IN CNAME '.$domain.'.';
            $lines[] = '_acme-challenge 3600 IN TXT "change-me"';
        }

        if (! $has('@', 'TXT')) {
            $lines[] = '@ 3600 IN TXT "v=spf1 a mx ~all"';
        }

        return $this->dns->import($zone, implode("\n", $lines)."\n");
    }

    /**
     * @param  array<int, string>  $ips
     */
    public function allowAxfr(DnsZone $zone, array $ips): HostTask
    {
        $clean = [];

        foreach ($ips as $ip) {
            $ip = trim((string) $ip);

            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) === false) {
                throw ValidationException::withMessages(['ips' => $ip.' is not an IP address.']);
            }

            if ($ip !== '') {
                $clean[] = $ip;
            }
        }

        $zone->update(['axfr_allow' => array_values(array_unique($clean))]);

        return $this->dns->apply($zone);
    }

    public function setPtr(DnsZone $zone, string $ip, string $target): HostTask
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw ValidationException::withMessages(['ip' => 'Use a valid IP address.']);
        }

        $target = rtrim(trim($target), '.');

        if (filter_var($target, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            throw ValidationException::withMessages(['target' => 'Use a host name, not a URL.']);
        }

        $reverse = implode('.', array_reverse(explode('.', $ip))).'.in-addr.arpa';
        $directory = storage_path('app/private/dns/ptr');
        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $path = $directory.'/'.$reverse.'.zone';
        file_put_contents($path, $reverse.'. 3600 IN SOA ns1.'.$zone->domain.'. admin.'.$zone->domain.". 1 3600 600 86400 3600\n".$reverse.'. 3600 IN PTR '.$target.".\n");

        return $this->dns->apply($zone);
    }

    /**
     * Sign the zone with DNSSEC. The keys are made on the host, so the panel
     * records the request and the DS record comes back in the task output.
     */
    public function enableDnssec(DnsZone $zone): HostTask
    {
        $zone->forceFill([
            'dnssec_ds' => ['status' => 'queued', 'algorithm' => 'ECDSAP256SHA256', 'at' => now()->toIso8601String()],
        ])->save();

        return $this->dns->queueCommands($zone, 'Enable DNSSEC for '.$zone->domain, [
            'dnssec-keygen -a ECDSAP256SHA256 -n ZONE '.escapeshellarg($zone->domain),
            'dnssec-keygen -f KSK -a ECDSAP256SHA256 -n ZONE '.escapeshellarg($zone->domain),
            'dnssec-signzone -o '.escapeshellarg($zone->domain).' /etc/bind/zones/'.$zone->domain.'.db',
            'rndc reload',
        ]);
    }

    /**
     * @param  array<int, string>  $ips
     */
    public function addSecondary(DnsZone $zone, array $ips): HostTask
    {
        $clean = [];

        foreach ($ips as $ip) {
            $ip = trim((string) $ip);

            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) === false) {
                throw ValidationException::withMessages(['secondary_ips' => $ip.' is not an IP address.']);
            }

            if ($ip !== '') {
                $clean[] = $ip;
            }
        }

        $zone->forceFill([
            'secondary_ips' => array_values(array_unique($clean)),
            'axfr_allow' => array_values(array_unique(array_merge($zone->axfr_allow ?? [], $clean))),
        ])->save();

        return $this->dns->queueCommands($zone, 'Secondary DNS for '.$zone->domain, [
            'echo '.escapeshellarg('also-notify { '.implode('; ', $clean).'; };').' >> /etc/bind/named.conf.local',
            'rndc reconfig',
            'rndc notify '.escapeshellarg($zone->domain),
        ]);
    }

    public function rollover(DnsZone $zone): HostTask
    {
        $zone->records()->where('name', 'default._domainkey')->where('type', 'TXT')->delete();
        $zone->update(['signed_at' => null]);

        if ($this->mail->dkim($zone) === null) {
            throw ValidationException::withMessages(['dkim' => 'The panel could not make a new key. Check the OpenSSL extension.']);
        }

        return $this->dns->sign($zone);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(DnsZone $zone): array
    {
        return [
            'template' => $zone->template,
            'axfrAllow' => $zone->axfr_allow ?? [],
            'secondaryIps' => $zone->secondary_ips ?? [],
            'dnssec' => $zone->dnssec_ds,
            'dkimSelector' => $zone->dkim_selector ?? 'default',
            'signedAt' => $zone->signed_at?->diffForHumans(),
            'templates' => ['basic', 'mail', 'wordpress'],
        ];
    }
}
