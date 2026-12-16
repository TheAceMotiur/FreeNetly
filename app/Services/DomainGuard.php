<?php

namespace App\Services;

use App\Models\ParkedDomain;
use App\Models\Subdomain;
use App\Models\User;
use App\Models\Website;

/**
 * One domain may hold one place only: a website, the main domain of an
 * account, or a parked name. Two places on one domain break Apache.
 */
class DomainGuard
{
    public function __construct(private readonly ApacheSites $sites) {}

    /**
     * The reason this domain is not free, or null when it is free.
     */
    public function conflict(string $domain, ?Website $ownSite = null): ?string
    {
        $domain = strtolower(trim($domain));

        $website = Website::where('domain', $domain)->first();

        if ($website !== null && $website->id !== $ownSite?->id) {
            $owner = $website->user?->domain ?: $website->domain;

            return "The domain {$domain} already belongs to the account {$owner}.";
        }

        if ($website === null && User::where('domain', $domain)->exists()) {
            return "The domain {$domain} is the main domain of a hosting account.";
        }

        if (ParkedDomain::where('domain', $domain)->exists()) {
            return "The domain {$domain} is already parked on another site.";
        }

        if (Subdomain::where('domain', $domain)->exists()) {
            return "The domain {$domain} is already a subdomain of another site.";
        }

        if ($this->sites->exists($domain)) {
            return "The domain {$domain} already has an Apache site.";
        }

        return null;
    }
}
