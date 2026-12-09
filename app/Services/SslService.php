<?php

namespace App\Services;

use App\Models\SslCertificate;
use App\Models\Website;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Certificate work is a host task: the panel writes the certbot command, and a
 * root host runs it. The panel never reports a certificate as issued before
 * certbot returns success.
 */
class SslService
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly CertificateInspector $inspector,
    ) {}

    public function request(Website $website, ?string $email = null): SslCertificate
    {
        $certificate = SslCertificate::query()->updateOrCreate(
            ['website_id' => $website->id],
            [
                'status' => 'queued',
                'requested_at' => now(),
                'last_error' => null,
            ],
        );

        $this->tasks->queue(
            $website->user,
            'ssl',
            'Request a certificate for '.$website->domain,
            $this->command($website, $email),
            $website,
        );

        return $certificate;
    }

    public function renew(Website $website): SslCertificate
    {
        $existing = SslCertificate::query()->where('website_id', $website->id)->first();

        $certificate = SslCertificate::query()->updateOrCreate(
            ['website_id' => $website->id],
            [
                'status' => $existing?->status === 'issued' ? 'issued' : 'queued',
                'requested_at' => now(),
                'last_error' => null,
            ],
        );

        $name = $website->domain;

        $this->tasks->queue(
            $website->user,
            'ssl',
            'Renew the certificate for '.$website->domain,
            (string) config('panel.acme.binary', 'certbot').' renew --cert-name '.escapeshellarg($name).' --quiet',
            $website,
        );

        return $certificate;
    }

    /**
     * Read the certificate file again, so the panel shows the real date.
     */
    public function refresh(Website $website): ?SslCertificate
    {
        return $this->inspector->sync($website);
    }

    public function command(Website $website, ?string $email = null): string
    {
        $email = $email ?: (string) (config('panel.acme.email') ?: 'admin@'.$website->domain);
        $webroot = $website->document_root !== '' ? $website->document_root : '/var/www/'.$website->domain.'/public_html';

        return (string) config('panel.acme.binary', 'certbot')
            .' certonly --webroot -w '.escapeshellarg($webroot)
            .' -d '.escapeshellarg($website->domain)
            .' -d '.escapeshellarg('www.'.$website->domain)
            .' --non-interactive --agree-tos -m '.escapeshellarg($email);
    }

    /**
     * Certificates that should be renewed now, oldest first. A site with a
     * pending certificate task is skipped, so one renewal is not queued twice.
     *
     * @return Collection<int, Website>
     */
    public function due(): Collection
    {
        return Website::query()
            ->where('ssl_enabled', true)
            ->whereDoesntHave('sslCertificate', fn (Builder $query) => $query->where('status', 'queued'))
            ->whereHas('sslCertificate', function ($query): void {
                $query->whereIn('status', ['issued', 'missing', 'failed'])
                    ->where(function ($inner): void {
                        $inner->whereNull('expires_at')
                            ->orWhere('expires_at', '<=', now()->addDays((int) config('panel.acme.renew_before_days', 30)));
                    });
            })
            ->with('sslCertificate')
            ->get();
    }
}
