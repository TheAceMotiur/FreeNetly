<?php

namespace App\Services;

use App\Models\Subdomain;
use App\Models\Website;
use RuntimeException;

/**
 * Tries Let's Encrypt for a new site, subdomain or account site.
 *
 * The caller keeps the site online on HTTP when the request fails. A missing
 * DNS record or a closed port 80 is common on a new site, so the answer is a
 * short note, not a fatal error.
 */
class AutoSsl
{
    public function __construct(
        private readonly ApacheSites $sites,
        private readonly Subdomains $subdomains,
    ) {}

    /**
     * Let's Encrypt rejects reserved addresses such as admin@freenetly.local.
     * Use the site domain when the panel has no usable contact address.
     */
    public function email(string $domain): string
    {
        $email = strtolower(trim((string) config('panel.acme_email')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            foreach (['.local', '.localhost', '.test', '.invalid', '.example'] as $suffix) {
                if (str_ends_with($email, $suffix)) {
                    return 'admin@'.$domain;
                }
            }

            return $email;
        }

        return 'admin@'.$domain;
    }

    /**
     * Let's Encrypt reads the domain from public DNS. Stop early when the A
     * record points somewhere else. An empty answer is not an error, because
     * a local DNS server may still answer for the domain.
     */
    public function dnsWarning(string $domain): ?string
    {
        $expected = (string) config('panel.dns_ip');

        if ($expected === '') {
            return null;
        }

        $records = @dns_get_record($domain, DNS_A) ?: [];
        $addresses = array_values(array_filter(array_column($records, 'ip')));

        if ($addresses === [] || in_array($expected, $addresses, true)) {
            return null;
        }

        return 'The DNS record for '.$domain.' points to '.implode(', ', $addresses)
            .', not to '.$expected.'. Change the A record first, then try again.';
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function website(Website $website): array
    {
        if ($warning = $this->dnsWarning($website->domain)) {
            return ['ok' => false, 'message' => $warning];
        }

        try {
            $this->sites->secure($website->domain, $this->email($website->domain));
        } catch (RuntimeException $exception) {
            report($exception);

            return ['ok' => false, 'message' => 'The certificate request failed: '.$exception->getMessage()];
        }

        $website->update(['https' => true]);

        Audit::log('site.https', 'Enabled HTTPS for '.$website->domain);

        return ['ok' => true, 'message' => ''];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function subdomain(Subdomain $subdomain): array
    {
        if ($warning = $this->dnsWarning($subdomain->domain)) {
            return ['ok' => false, 'message' => $warning];
        }

        try {
            $this->subdomains->secure($subdomain, $this->email($subdomain->domain));
        } catch (RuntimeException $exception) {
            report($exception);

            return ['ok' => false, 'message' => 'The certificate request failed: '.$exception->getMessage()];
        }

        Audit::log('subdomain.https', 'Enabled HTTPS for '.$subdomain->domain);

        return ['ok' => true, 'message' => ''];
    }
}
