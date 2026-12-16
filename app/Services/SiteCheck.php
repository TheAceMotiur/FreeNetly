<?php

namespace App\Services;

use App\Models\DnsZone;
use App\Models\Website;
use Throwable;

/**
 * A setup check for one website: DNS, HTTP, HTTPS, files and mail records.
 */
class SiteCheck
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @return list<array{label: string, status: string, text: string, fix_url?: string, fix_label?: string}>
     */
    public function check(Website $website): array
    {
        $domain = $website->domain;
        $rows = [];
        $data = null;

        try {
            $raw = $this->helper->run('site:check', $domain);
            $decoded = json_decode($raw, true);
            $data = is_array($decoded) ? $decoded : null;
        } catch (Throwable $exception) {
            $rows[] = [
                'label' => 'Server check',
                'status' => 'fail',
                'text' => 'The check could not run: '.$exception->getMessage(),
            ];
        }

        if ($data === null) {
            return $rows;
        }

        $dns = array_values(array_filter((array) ($data['dns'] ?? []), 'is_string'));
        $expected = trim((string) config('panel.dns_ip'));

        if ($dns === []) {
            $rows[] = [
                'label' => 'DNS points here',
                'status' => 'fail',
                'text' => 'No A record was found for '.$domain.'.',
                'fix_url' => route('dns.index'),
                'fix_label' => 'Open DNS zone',
            ];
        } elseif ($expected !== '' && ! in_array($expected, $dns, true)) {
            $rows[] = [
                'label' => 'DNS points here',
                'status' => 'fail',
                'text' => 'The DNS record points to '.implode(', ', $dns).', not to '.$expected.'.',
                'fix_url' => route('dns.index'),
                'fix_label' => 'Open DNS zone',
            ];
        } else {
            $rows[] = [
                'label' => 'DNS points here',
                'status' => 'ok',
                'text' => 'The A record points to '.implode(', ', $dns).'.',
            ];
        }

        $httpCode = (string) ($data['http_code'] ?? '000');
        $rows[] = [
            'label' => 'HTTP answers',
            'status' => str_starts_with($httpCode, '2') || str_starts_with($httpCode, '3') ? 'ok' : 'fail',
            'text' => $httpCode === '000'
                ? 'The site does not answer on HTTP.'
                : 'The site answers on HTTP with code '.$httpCode.'.',
        ];

        $https = (bool) ($data['https'] ?? false);
        $httpsCode = (string) ($data['https_code'] ?? '000');
        $days = (int) ($data['cert_days'] ?? -1);

        if (! $https) {
            $rows[] = [
                'label' => 'HTTPS',
                'status' => 'warn',
                'text' => 'HTTPS is off for this site.',
                'fix_url' => route('websites.index'),
                'fix_label' => 'Turn on HTTPS',
            ];
        } elseif ($days < 0) {
            $rows[] = [
                'label' => 'HTTPS',
                'status' => 'fail',
                'text' => 'The HTTPS certificate cannot be read.',
                'fix_url' => route('websites.index'),
                'fix_label' => 'Open Websites',
            ];
        } elseif ($days < 7) {
            $rows[] = [
                'label' => 'HTTPS',
                'status' => 'fail',
                'text' => 'The HTTPS certificate ends in '.$days.' days.',
                'fix_url' => route('websites.index'),
                'fix_label' => 'Open Websites',
            ];
        } elseif ($days < 21 || (! str_starts_with($httpsCode, '2') && ! str_starts_with($httpsCode, '3'))) {
            $rows[] = [
                'label' => 'HTTPS',
                'status' => 'warn',
                'text' => $days < 21
                    ? 'The HTTPS certificate ends in '.$days.' days.'
                    : 'The site does not answer on HTTPS with code '.$httpsCode.'.',
                'fix_url' => route('websites.index'),
                'fix_label' => 'Open Websites',
            ];
        } else {
            $rows[] = [
                'label' => 'HTTPS',
                'status' => 'ok',
                'text' => 'HTTPS works and the certificate has '.$days.' days left.',
            ];
        }

        $files = (bool) ($data['files'] ?? false);
        $index = (bool) ($data['index'] ?? false);

        $rows[] = [
            'label' => 'Site files',
            'status' => $files ? 'ok' : 'fail',
            'text' => $files ? 'The site folder has files.' : 'The site folder is empty.',
            'fix_url' => route('files.browse', $website),
            'fix_label' => 'Open File manager',
        ];

        $rows[] = [
            'label' => 'Index file',
            'status' => $index ? 'ok' : 'warn',
            'text' => $index
                ? 'The site has an index file.'
                : 'No index.php or index.html was found in the site root.',
            'fix_url' => route('files.browse', $website),
            'fix_label' => 'Open File manager',
        ];

        $zone = DnsZone::where('domain', $domain)->first();
        $records = $zone === null ? collect() : $zone->records()->get();

        $mx = $records->contains(fn ($record): bool => strtoupper((string) $record->type) === 'MX');
        $spf = $records->contains(fn ($record): bool => strtoupper((string) $record->type) === 'TXT'
            && str_starts_with(strtolower(trim((string) $record->content)), 'v=spf1'));
        $dmarc = $records->contains(fn ($record): bool => strtoupper((string) $record->type) === 'TXT'
            && str_starts_with(strtolower(trim((string) $record->content)), 'v=dmarc1'));

        foreach ([
            ['MX record', $mx, 'The zone has an MX record.', 'The zone has no MX record.'],
            ['SPF record', $spf, 'The zone has an SPF record.', 'The zone has no SPF record.'],
            ['DMARC record', $dmarc, 'The zone has a DMARC record.', 'The zone has no DMARC record.'],
        ] as [$label, $ok, $good, $bad]) {
            $rows[] = [
                'label' => $label,
                'status' => $ok ? 'ok' : 'warn',
                'text' => $ok ? $good : $bad,
                'fix_url' => route('dns.index'),
                'fix_label' => 'Open DNS zone',
            ];
        }

        return $rows;
    }
}
