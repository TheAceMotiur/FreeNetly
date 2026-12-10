<?php

namespace App\Services;

use App\Models\DnsRecord;
use App\Models\Website;
use Illuminate\Validation\ValidationException;

/**
 * Checks the mail DNS of one domain: MX, SPF, DKIM, DMARC and the A record.
 * The score is the share of checks that pass. PTR needs a network lookup, so
 * the panel shows it as a separate manual check.
 */
class Deliverability
{
    public function __construct(
        private readonly DnsZoneService $dns,
        private readonly MailProvisioner $mail,
    ) {}

    /**
     * @return array{score: int, grade: string, checks: array<int, array<string, mixed>>, note: string}
     */
    public function report(Website $website): array
    {
        $zone = $this->dns->ensure($website);
        $records = $zone->records()->get();
        $domain = $zone->domain;

        $checks = [];
        $checks[] = $this->check('A record', $records->where('type', 'A')->isNotEmpty(), 'The site has no A record.', 'Check the DNS zone.');
        $checks[] = $this->check('MX record', $records->where('type', 'MX')->isNotEmpty(), 'No MX record. Mail cannot arrive.', 'Add MX 10 mail.'.$domain.'.');
        $checks[] = $this->check('SPF', $this->txt($records, '@', 'v=spf1'), 'No SPF record. Spoofing is easier.', 'Add TXT v=spf1 a mx ~all.');
        $checks[] = $this->check('DKIM', $this->txt($records, 'default._domainkey', 'v=DKIM1'), 'No DKIM key. Mail can land in spam.', 'Use the DKIM button in the DNS tools.');
        $checks[] = $this->check('DMARC', $this->txt($records, '_dmarc', 'v=DMARC1'), 'No DMARC policy.', 'Add TXT _dmarc v=DMARC1; p=none;');

        $passed = count(array_filter($checks, fn (array $check): bool => $check['pass'] === true));
        $score = (int) round($passed / max(1, count($checks)) * 100);
        $grade = $score >= 90 ? 'A' : ($score >= 75 ? 'B' : ($score >= 60 ? 'C' : ($score >= 40 ? 'D' : 'F')));

        return [
            'score' => $score,
            'grade' => $grade,
            'checks' => $checks,
            'note' => 'PTR is not checked here. Ask the network owner to set it to mail.'.$domain.'.',
        ];
    }

    public function fix(Website $website, string $check): int
    {
        $zone = $this->dns->ensure($website);
        $domain = $zone->domain;

        return match ($check) {
            'spf' => $this->dns->import($zone, "@ 3600 IN TXT \"v=spf1 a mx ~all\"\n"),
            'dmarc' => $this->dns->import($zone, "_dmarc 3600 IN TXT \"v=DMARC1; p=none;\"\n"),
            'mx' => $this->dns->import($zone, '@ 3600 IN MX 10 mail.'.$domain."\n"),
            'dkim' => $this->mail->dkim($zone) !== null ? 1 : 0,
            default => throw ValidationException::withMessages(['check' => 'The panel cannot fix this check.']),
        };
    }

    /**
     * @return array{name: string, pass: bool, message: string, fix: string, action: string|null}
     */
    private function check(string $name, bool $pass, string $problem, string $fix): array
    {
        return [
            'name' => $name,
            'pass' => $pass,
            'message' => $pass ? 'OK' : $problem,
            'fix' => $fix,
            'action' => $pass ? null : strtolower($name === 'A record' ? 'none' : $name),
        ];
    }

    private function txt($records, string $name, string $needle): bool
    {
        return $records
            ->where('type', 'TXT')
            ->where('name', $name)
            ->contains(fn (DnsRecord $record): bool => str_contains((string) $record->content, $needle));
    }
}
