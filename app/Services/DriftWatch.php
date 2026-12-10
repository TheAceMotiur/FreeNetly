<?php

namespace App\Services;

use App\Models\DnsZone;
use App\Models\SslCertificate;
use App\Models\User;

/**
 * Compares what the panel holds with what is written on the host: the DNS
 * zone file and the certificate end date. A change made outside the panel
 * shows up here instead of after the site stops working.
 */
final class DriftWatch
{
    public function __construct(
        private readonly DnsZoneService $dns,
        private readonly PanelEvents $events,
        private readonly ScheduleAlerts $alerts,
    ) {}

    /**
     * @return array{checked: int, drifted: array<int, string>}
     */
    public function run(int $limit = 100): array
    {
        $checked = 0;
        $byOwner = [];
        $lines = [];

        foreach (DnsZone::query()->with('website:id,domain,user_id')->limit($limit)->get() as $zone) {
            $checked++;
            $ownerId = $zone->website?->user_id;
            $path = $this->dns->path($zone);

            if (! is_file($path)) {
                $line = $zone->domain.': the zone file is not on this server yet.';
                $lines[] = $line;
                $this->attach($byOwner, $ownerId, $line);

                continue;
            }

            $expected = $this->lines($this->dns->render($zone));
            $written = $this->lines((string) file_get_contents($path));

            if ($expected === $written) {
                continue;
            }

            $missing = count(array_diff($expected, $written));
            $extra = count(array_diff($written, $expected));
            $line = $zone->domain.': '.$missing.' record line(s) from the panel are missing from the zone file and '.$extra.' line(s) are there that the panel does not hold.';
            $lines[] = $line;
            $this->attach($byOwner, $ownerId, $line);
        }

        $certificates = SslCertificate::query()
            ->with('website:id,domain,user_id')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now()->addDays(14))
            ->limit(100)
            ->get();

        foreach ($certificates as $certificate) {
            $line = ($certificate->website?->domain ?? 'A site').': the certificate ends '.$certificate->expires_at?->format('M j, Y').'. Renew it.';
            $lines[] = $line;
            $this->attach($byOwner, $certificate->website?->user_id, $line);
        }

        $this->events->record(
            'drift',
            $lines === [] ? 'ok' : 'failed',
            $lines === [] ? $checked.' zone(s) match the host.' : implode(' ', $lines),
            ['checked' => $checked, 'drifted' => count($lines)],
        );

        foreach ($byOwner as $ownerId => $ownerLines) {
            $owner = User::query()->find($ownerId);

            if ($owner instanceof User) {
                $this->alerts->raiseForUser($owner, 'drift', implode(' ', $ownerLines));
            }
        }

        return ['checked' => $checked, 'drifted' => $lines];
    }

    /**
     * @return array<int, string>
     */
    public function lines(string $text): array
    {
        $rows = [];

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim((string) preg_replace('/\s+/', ' ', $line));

            if ($line === '' || str_starts_with($line, ';') || str_contains($line, '; serial')) {
                continue;
            }

            $rows[] = $line;
        }

        return $rows;
    }

    /**
     * @param  array<int, array<int, string>>  $byOwner
     */
    private function attach(array &$byOwner, ?int $ownerId, string $line): void
    {
        if ($ownerId === null) {
            return;
        }

        $byOwner[$ownerId][] = $line;
    }
}
