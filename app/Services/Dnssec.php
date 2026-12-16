<?php

namespace App\Services;

use App\Models\DnsZone;

/**
 * BIND signs an enabled zone with its default DNSSEC policy. The helper
 * returns the DS record lines that the customer gives to the registrar.
 */
class Dnssec
{
    public function __construct(private readonly PanelHelper $helper) {}

    public function enable(DnsZone $zone): void
    {
        $output = $this->helper->run('dns:dnssec-enable', $zone->domain);
        $zone->update([
            'dnssec_enabled' => true,
            'dnssec_ds' => $this->ds($output),
            'dnssec_checked_at' => now(),
        ]);
    }

    public function refresh(DnsZone $zone): void
    {
        $output = $this->helper->run('dns:dnssec-ds', $zone->domain);
        $ds = $this->ds($output);
        $zone->update([
            'dnssec_enabled' => true,
            'dnssec_ds' => $ds ?? $zone->dnssec_ds,
            'dnssec_checked_at' => now(),
        ]);
    }

    public function disable(DnsZone $zone): void
    {
        $this->helper->run('dns:dnssec-disable', $zone->domain);
        $zone->update([
            'dnssec_enabled' => false,
            'dnssec_ds' => null,
            'dnssec_checked_at' => now(),
        ]);
    }

    /**
     * The helper prints one "ds=" line for each DS record.
     */
    private function ds(string $output): ?string
    {
        $lines = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim($line);

            if (str_starts_with($line, 'ds=')) {
                $value = trim(substr($line, 3));

                if ($value !== '') {
                    $lines[] = $value;
                }
            }
        }

        return $lines === [] ? null : implode("\n", $lines);
    }
}
