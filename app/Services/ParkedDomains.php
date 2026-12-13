<?php

namespace App\Services;

use App\Models\ParkedDomain;
use App\Models\User;
use App\Models\Website;

/**
 * Parked domains are extra ServerAlias names on one site vhost.
 */
class ParkedDomains
{
    public function __construct(private readonly PanelHelper $helper) {}

    public function park(User $user, Website $website, string $domain): ParkedDomain
    {
        $this->helper->run('alias:add', $website->domain, $domain);

        return ParkedDomain::create([
            'user_id' => $user->id,
            'website_id' => $website->id,
            'domain' => $domain,
        ]);
    }

    public function unpark(ParkedDomain $parked): void
    {
        $this->helper->run('alias:remove', $parked->website->domain, $parked->domain);
        $parked->delete();
    }
}
