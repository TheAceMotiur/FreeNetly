<?php

namespace App\Services;

use App\Models\SslCertificate;
use App\Models\User;
use App\Models\Website;

/**
 * Requests a certificate for every SSL site that has none, and warns the owner
 * before a certificate runs out. One warning per week.
 */
class AutoSsl
{
    public function __construct(
        private readonly SslService $ssl,
        private readonly HostTaskService $tasks,
        private readonly PanelMailer $mailer,
    ) {}

    /**
     * @return array{requested: int, alerted: int}
     */
    public function run(): array
    {
        $requested = 0;
        $alerted = 0;

        $sites = Website::query()
            ->where('ssl_enabled', true)
            ->where('autossl', true)
            ->with('sslCertificate')
            ->get();

        foreach ($sites as $site) {
            $certificate = $site->sslCertificate;

            if ($certificate !== null && in_array($certificate->status, ['issued', 'queued'], true)) {
                continue;
            }

            if ($this->tasks->hasPending($site, 'ssl')) {
                continue;
            }

            $this->ssl->request($site);
            $requested++;
        }

        $expiring = SslCertificate::query()
            ->where('status', 'issued')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now()->addDays(14))
            ->with('website.user')
            ->get();

        foreach ($expiring as $certificate) {
            if ($certificate->website === null) {
                continue;
            }

            if ($certificate->alerted_at !== null && $certificate->alerted_at->gt(now()->subWeek())) {
                continue;
            }

            $owner = $certificate->website->user;

            if ($owner instanceof User && $owner->notify_ssl) {
                $this->mailer->sslExpiry($owner, $certificate->website, $certificate);
            }

            $certificate->update(['alerted_at' => now()]);
            $alerted++;
        }

        return ['requested' => $requested, 'alerted' => $alerted];
    }
}
