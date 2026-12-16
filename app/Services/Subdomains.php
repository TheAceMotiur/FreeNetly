<?php

namespace App\Services;

use App\Models\DnsZone;
use App\Models\Subdomain;
use App\Models\User;
use App\Models\Website;
use RuntimeException;
use Throwable;

/**
 * Subdomains are extra Apache sites with their own folder inside the site of
 * the parent domain. The folder stays in the parent folder so the site tools
 * and the file manager can reach it.
 */
class Subdomains
{
    public function __construct(
        private readonly PanelHelper $helper,
        private readonly DnsZones $dns,
    ) {}

    public function create(User $user, Website $website, string $prefix): Subdomain
    {
        $domain = $prefix.'.'.$website->domain;
        $root = $prefix;

        $this->helper->run('subdomain:add', $domain, $website->domain, $root);

        try {
            $subdomain = Subdomain::create([
                'user_id' => $website->user_id,
                'website_id' => $website->id,
                'prefix' => $prefix,
                'domain' => $domain,
                'root' => $root,
            ]);
        } catch (Throwable $exception) {
            try {
                $this->helper->run('subdomain:remove', $domain);
            } catch (Throwable $cleanup) {
                report($cleanup);
            }

            throw $exception;
        }

        $zone = DnsZone::where('domain', $website->domain)->first();
        $exists = $zone !== null && $zone->records()
            ->where('name', $prefix)
            ->where('type', 'A')
            ->where('content', $zone->ip)
            ->exists();

        if ($zone !== null && ! $exists) {
            $record = $zone->records()->create([
                'name' => $prefix,
                'type' => 'A',
                'content' => $zone->ip,
                'ttl' => 3600,
            ]);
            $subdomain->update(['dns_record_id' => $record->id]);

            try {
                $this->dns->sync($zone);
            } catch (RuntimeException $exception) {
                $record->delete();
                $subdomain->delete();

                try {
                    $this->helper->run('subdomain:remove', $domain);
                } catch (Throwable $cleanup) {
                    report($cleanup);
                }

                throw $exception;
            }
        }

        return $subdomain;
    }

    public function secure(Subdomain $subdomain, string $email): void
    {
        $website = $subdomain->website;

        if ($website === null) {
            throw new RuntimeException('The parent site of the subdomain is gone.');
        }

        $this->helper->run('subdomain:secure', $subdomain->domain, $website->domain, $subdomain->root, $email);
        $subdomain->update(['https' => true]);
    }

    public function delete(Subdomain $subdomain): void
    {
        $this->helper->run('subdomain:remove', $subdomain->domain);

        $website = $subdomain->website;
        $zone = $website === null ? null : DnsZone::where('domain', $website->domain)->first();
        $recordId = $subdomain->dns_record_id;
        $subdomain->delete();

        if ($zone !== null && $recordId !== null) {
            $removed = $zone->records()->where('id', $recordId)->delete();

            if ($removed > 0) {
                try {
                    $this->dns->sync($zone);
                } catch (RuntimeException $exception) {
                    report($exception);
                }
            }
        }
    }

    /**
     * Remove the subdomain sites before a website is deleted.
     */
    public function removeForWebsite(Website $website): void
    {
        foreach (Subdomain::where('website_id', $website->id)->get() as $subdomain) {
            $this->helper->run('subdomain:remove', $subdomain->domain);
            $subdomain->delete();
        }
    }
}
