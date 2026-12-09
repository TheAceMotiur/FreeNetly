<?php

namespace App\Services;

use App\Models\SslCertificate;
use App\Models\Website;
use Illuminate\Support\Carbon;

/**
 * Reads the certificate file certbot wrote and copies its state into the panel.
 * The panel reports "issued" only after it read a real file with a real date.
 */
class CertificateInspector
{
    public function path(string $domain): string
    {
        return rtrim((string) config('panel.ssl.directory', '/etc/letsencrypt/live'), '/')
            .'/'.$domain.'/fullchain.pem';
    }

    public function sync(Website $website): ?SslCertificate
    {
        $certificate = SslCertificate::query()->firstOrCreate(
            ['website_id' => $website->id],
            ['status' => 'none'],
        );

        $path = $this->path($website->domain);

        if (! is_file($path) || ! is_readable($path)) {
            if ($certificate->status === 'issued') {
                $certificate->update([
                    'status' => 'missing',
                    'last_error' => 'The certificate file '.$path.' is not readable.',
                ]);
            }

            return $certificate->refresh();
        }

        $parsed = $this->parse($path);

        if ($parsed === null) {
            $certificate->update([
                'status' => 'failed',
                'last_error' => 'The certificate file '.$path.' could not be read.',
            ]);

            return $certificate->refresh();
        }

        $certificate->update([
            'status' => 'issued',
            'issuer' => $this->issuer($parsed),
            'expires_at' => isset($parsed['validTo_time_t'])
                ? Carbon::createFromTimestamp((int) $parsed['validTo_time_t'])
                : null,
            'cert_path' => $path,
            'issued_at' => now(),
            'last_error' => null,
        ]);

        return $certificate->refresh();
    }

    /**
     * @return array{checked: int, issued: int}
     */
    public function syncAll(): array
    {
        $checked = 0;
        $issued = 0;

        foreach (SslCertificate::query()->with('website')->get() as $certificate) {
            if (! $certificate->website instanceof Website) {
                continue;
            }

            $checked++;

            if ($this->sync($certificate->website)?->status === 'issued') {
                $issued++;
            }
        }

        return ['checked' => $checked, 'issued' => $issued];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parse(string $path): ?array
    {
        if (! function_exists('openssl_x509_parse')) {
            return null;
        }

        $contents = file_get_contents($path);

        if ($contents === false || $contents === '') {
            return null;
        }

        $parsed = openssl_x509_parse($contents);

        return is_array($parsed) ? $parsed : null;
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function issuer(array $parsed): ?string
    {
        $issuer = $parsed['issuer'] ?? null;

        if (! is_array($issuer)) {
            return null;
        }

        foreach (['O', 'CN', 'C'] as $key) {
            $value = $issuer[$key] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
