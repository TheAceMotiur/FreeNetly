<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * Wildcard certificates and the TLS transport settings around them. A wildcard
 * needs a DNS-01 challenge, so the host runs certbot with a manual hook and the
 * panel tells the user which TXT record to publish first.
 */
class CertificateInventory
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly WebsiteFileService $files,
    ) {}

    public function wildcard(Website $website, User $actor): HostTask
    {
        if (str_starts_with($website->domain, 'www.')) {
            throw ValidationException::withMessages(['domain' => 'Use the base domain for a wildcard certificate.']);
        }

        $website->forceFill(['wildcard_ssl' => true])->save();
        $directory = storage_path('app/private/ssl/'.$website->domain);
        File::ensureDirectoryExists($directory, 0750, true);

        $challenge = '_acme-challenge.'.$website->domain.' 300 IN TXT "<token from certbot>"'."\n";
        file_put_contents($directory.'/dns-challenge.txt', $challenge);

        return $this->tasks->queue($actor, 'ssl', 'Wildcard certificate for '.$website->domain, [
            'certbot certonly --manual --preferred-challenges dns --cert-name '.escapeshellarg($website->domain)
                .' -d '.escapeshellarg($website->domain).' -d '.escapeshellarg('*.'.$website->domain)
                .' --agree-tos --non-interactive',
            'apache2ctl configtest',
            'systemctl reload apache2',
        ], $website);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Website $website): array
    {
        return [
            'hsts' => (bool) $website->hsts,
            'ocspStapling' => (bool) $website->ocsp_stapling,
            'wildcard' => (bool) $website->wildcard_ssl,
            'challenge' => $this->challenge($website),
            'files' => $this->files($website),
        ];
    }

    public function transport(Website $website, User $actor, bool $hsts, bool $ocsp): HostTask
    {
        if ($hsts && ! $website->ssl_enabled) {
            throw ValidationException::withMessages(['hsts' => 'Turn on SSL before HSTS.']);
        }

        $website->forceFill(['hsts' => $hsts, 'ocsp_stapling' => $ocsp])->save();

        return $this->tasks->queue($actor, 'ssl', 'TLS settings for '.$website->domain, [
            'apache2ctl configtest',
            'systemctl reload apache2',
        ], $website);
    }

    private function challenge(Website $website): ?string
    {
        $path = storage_path('app/private/ssl/'.$website->domain.'/dns-challenge.txt');

        return is_file($path) ? trim((string) file_get_contents($path)) : null;
    }

    /**
     * @return array<int, array{name: string, size: int}>
     */
    private function files(Website $website): array
    {
        $directory = storage_path('app/private/ssl/'.$website->domain);

        if (! is_dir($directory)) {
            return [];
        }

        return collect(File::files($directory))
            ->map(fn ($file): array => ['name' => $file->getFilename(), 'size' => $file->getSize()])
            ->values()
            ->all();
    }
}
