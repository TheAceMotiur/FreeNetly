<?php

namespace App\Services;

use App\Models\Website;

/**
 * Reads the certificate file of one site and reports its state.
 *
 * The virtual host points at <ssl.directory>/<domain>/fullchain.pem, so this
 * reads the same file the web server serves.
 */
final class SslInspector
{
    /**
     * @return array{status: string, label: string, issuer: string|null, expiresAt: string|null, daysLeft: int|null, path: string}
     */
    public function status(Website $website): array
    {
        $path = $this->path($website);

        if (! $website->ssl_enabled) {
            return $this->row('disabled', 'TLS is off for this site', null, null, null, $path);
        }

        if (! is_file($path) || ! is_readable($path)) {
            return $this->row('missing', 'No certificate file on this server', null, null, null, $path);
        }

        $parsed = @openssl_x509_parse((string) file_get_contents($path));

        if (! is_array($parsed)) {
            return $this->row('unknown', 'The certificate file could not be read', null, null, null, $path);
        }

        $expires = $parsed['validTo_time_t'] ?? null;
        $daysLeft = is_int($expires) ? (int) floor(($expires - time()) / 86400) : null;
        $expiresAt = is_int($expires) ? date('M j, Y', $expires) : null;
        $issuer = isset($parsed['issuer']['CN']) && is_string($parsed['issuer']['CN'])
            ? $parsed['issuer']['CN']
            : null;

        [$status, $label] = match (true) {
            $daysLeft === null => ['unknown', 'Certificate date is unknown'],
            $daysLeft < 0 => ['expired', 'Certificate expired'],
            $daysLeft <= 30 => ['expiring', 'Certificate expires in '.$daysLeft.' days'],
            default => ['valid', 'Certificate valid for '.$daysLeft.' days'],
        };

        return $this->row($status, $label, $issuer, $expiresAt, $daysLeft, $path);
    }

    public function path(Website $website): string
    {
        return rtrim((string) config('panel.ssl.directory'), '/').'/'.$website->domain.'/fullchain.pem';
    }

    /**
     * @return array{status: string, label: string, issuer: string|null, expiresAt: string|null, daysLeft: int|null, path: string}
     */
    private function row(
        string $status,
        string $label,
        ?string $issuer,
        ?string $expiresAt,
        ?int $daysLeft,
        string $path,
    ): array {
        return [
            'status' => $status,
            'label' => $label,
            'issuer' => $issuer,
            'expiresAt' => $expiresAt,
            'daysLeft' => $daysLeft,
            'path' => $path,
        ];
    }
}
