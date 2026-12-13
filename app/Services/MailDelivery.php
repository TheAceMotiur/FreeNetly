<?php

namespace App\Services;

use App\Models\Mailbox;
use Throwable;

/**
 * Checks the public DNS that other mail servers read, and the local mail queue.
 */
class MailDelivery
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @return list<array{domain: string, checks: list<array{name: string, ok: bool, found: string, hint: string}>}>
     */
    public function domains(): array
    {
        $names = Mailbox::query()->pluck('email')
            ->map(fn ($email) => strtolower(substr((string) strrchr((string) $email, '@'), 1)))
            ->filter()
            ->unique()
            ->values();

        $expected = (string) config('panel.dns_ip');
        $results = [];

        foreach ($names as $domain) {
            $results[] = ['domain' => $domain, 'checks' => $this->checks($domain, $expected)];
        }

        return $results;
    }

    /**
     * @return list<array{name: string, ok: bool, found: string, hint: string}>
     */
    public function checks(string $domain, string $expectedIp = ''): array
    {
        $mx = $this->records($domain, DNS_MX);
        $spf = $this->txt($domain, 'v=spf1');
        $dmarc = $this->txt('_dmarc.'.$domain, 'v=DMARC1');
        $dkim = $this->txt('freenetly._domainkey.'.$domain, 'v=DKIM1')
            ?? $this->txt('mail._domainkey.'.$domain, 'v=DKIM1');

        $hosts = array_map(fn ($row) => rtrim((string) $row['target'], '.'), $mx);
        $ptr = $expectedIp !== '' ? (string) @gethostbyaddr($expectedIp) : '';

        return [
            [
                'name' => 'MX record',
                'ok' => $mx !== [],
                'found' => $hosts !== [] ? implode(', ', $hosts) : 'none',
                'hint' => 'Add an MX record for '.$domain.' that points to mail.'.$domain.'.',
            ],
            [
                'name' => 'SPF record',
                'ok' => $spf !== null,
                'found' => $spf ?? 'none',
                'hint' => 'Add a TXT record: v=spf1 a mx -all',
            ],
            [
                'name' => 'DKIM record',
                'ok' => $dkim !== null,
                'found' => $dkim !== null ? 'a key is published' : 'none',
                'hint' => 'Press "Make DKIM key" on this page.',
            ],
            [
                'name' => 'DMARC record',
                'ok' => $dmarc !== null,
                'found' => $dmarc ?? 'none',
                'hint' => 'Add a TXT record at _dmarc.'.$domain.': v=DMARC1; p=none',
            ],
            [
                'name' => 'PTR of the mail address',
                'ok' => $expectedIp !== '' && $ptr !== '' && $ptr !== $expectedIp,
                'found' => $ptr !== '' ? $ptr : 'none',
                'hint' => 'Ask your network provider for a PTR record for '.($expectedIp !== '' ? $expectedIp : 'the server address').'.',
            ],
        ];
    }

    /**
     * Make a signing key and return the DNS record for it.
     *
     * @return array{name: string, txt: string}
     */
    public function makeDkim(string $domain): array
    {
        $output = $this->helper->runLong('mail:dkim', $domain);
        $name = null;
        $txt = null;

        foreach (explode("\n", $output) as $line) {
            if (str_starts_with($line, 'name=')) {
                $name = substr($line, 5);
            } elseif (str_starts_with($line, 'txt=')) {
                $txt = substr($line, 4);
            }
        }

        if ($name === null || $txt === null || $txt === '') {
            throw new \RuntimeException('The helper did not report the DKIM record.');
        }

        return ['name' => $name, 'txt' => $txt];
    }

    public function queue(): string
    {
        try {
            return $this->helper->run('mail:queue');
        } catch (Throwable $exception) {
            return 'The mail queue cannot be read: '.$exception->getMessage();
        }
    }

    /**
     * Count the messages that wait in the Postfix queue.
     */
    public function queueCount(): int
    {
        $count = 0;

        foreach (explode("\n", $this->queue()) as $line) {
            // A queue line starts with the message id, for example 4XyZ1a2b3c.
            if (preg_match('/^[0-9A-F]{5,}[!*]?\s/', $line) === 1) {
                $count++;
            }
        }

        return $count;
    }

    public function flush(): void
    {
        $this->helper->run('mail:flush');
    }

    public function clear(): void
    {
        $this->helper->run('mail:clear');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function records(string $name, int $type): array
    {
        $rows = @dns_get_record($name, $type);

        return is_array($rows) ? $rows : [];
    }

    private function txt(string $name, string $prefix): ?string
    {
        foreach ($this->records($name, DNS_TXT) as $row) {
            $text = (string) ($row['txt'] ?? '');

            if (str_starts_with($text, $prefix)) {
                return $text;
            }
        }

        return null;
    }
}
