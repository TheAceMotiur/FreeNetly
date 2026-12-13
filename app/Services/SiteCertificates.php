<?php

namespace App\Services;

/**
 * Reads the certificate of every site with HTTPS, and asks certbot to renew.
 * The certificate files belong to root, so the helper reads them.
 */
class SiteCertificates
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @return list<array{domain: string, file: string, present: bool, days: int, until: string}>
     */
    public function list(): array
    {
        $data = json_decode($this->helper->run('cert:expiry'), true);

        if (! is_array($data)) {
            return [];
        }

        $certs = [];

        foreach ($data as $row) {
            if (! is_array($row) || empty($row['domain'])) {
                continue;
            }

            $certs[] = [
                'domain' => (string) $row['domain'],
                'file' => (string) ($row['file'] ?? ''),
                'present' => (bool) ($row['present'] ?? false),
                'days' => (int) ($row['days'] ?? -1),
                'until' => (string) ($row['until'] ?? ''),
            ];
        }

        return $certs;
    }

    /**
     * Run certbot renew now. The normal timer also does this; the button is
     * for the moment a certificate must come back at once.
     */
    public function renew(): string
    {
        return $this->helper->runLong('cert:renew');
    }
}
