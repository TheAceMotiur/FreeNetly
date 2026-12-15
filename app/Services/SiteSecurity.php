<?php

namespace App\Services;

use App\Models\Website;

/**
 * Scans a site for malware and switches the web attack filter on or off.
 */
class SiteSecurity
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @return array{scanned: int, threats: list<string>}
     */
    public function scan(Website $website): array
    {
        $output = $this->helper->runLong('site:scan', $website->domain);
        $scanned = 0;
        $threats = [];

        foreach (explode("\n", $output) as $line) {
            $line = trim($line);

            if (str_starts_with($line, 'scanned=')) {
                $scanned = (int) substr($line, 8);
            } elseif (str_starts_with($line, 'threat=')) {
                $threats[] = substr($line, 7);
            }
        }

        $website->update([
            'last_scan_at' => now(),
            'last_scan_ok' => $threats === [],
            'last_scan_result' => $threats === [] ? null : implode("\n", array_slice($threats, 0, 50)),
        ]);

        return ['scanned' => $scanned, 'threats' => $threats];
    }

    public function waf(Website $website, bool $on): void
    {
        $this->helper->run('site:waf', $website->domain, $on ? 'on' : 'off');
        $website->update(['waf_enabled' => $on]);
    }
}
