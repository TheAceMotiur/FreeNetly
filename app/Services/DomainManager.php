<?php

namespace App\Services;

use App\Enums\ResourceStatus;
use App\Enums\WebServerEngine;
use App\Models\User;
use App\Models\Website;
use Illuminate\Validation\ValidationException;

/**
 * Adds a subdomain, an addon domain or an alias to an account. Each one is a
 * website row, so DNS, SSL, files and mail work the same way as the main site.
 */
class DomainManager
{
    public const KINDS = ['subdomain', 'addon', 'alias'];

    public function __construct(private readonly DnsZoneService $dns) {}

    public function add(Website $parent, string $domain, string $kind = 'subdomain'): Website
    {
        $domain = strtolower(trim($domain));

        if (! in_array($kind, self::KINDS, true)) {
            throw ValidationException::withMessages(['kind' => 'Choose subdomain, addon or alias.']);
        }

        if (preg_match('/^(?!-)[a-z0-9-]{1,63}(\.[a-z0-9-]{1,63})+$/', $domain) !== 1) {
            throw ValidationException::withMessages(['domain' => 'Use a name such as shop.example.com.']);
        }

        if (Website::query()->where('domain', $domain)->exists()) {
            throw ValidationException::withMessages(['domain' => 'The name '.$domain.' is already on this server.']);
        }

        $website = Website::query()->create([
            'user_id' => $parent->user_id,
            'parent_id' => $parent->id,
            'domain' => $domain,
            'engine' => WebServerEngine::Apache,
            'document_root' => $kind === 'alias'
                ? $parent->document_root
                : app(AccountHome::class)->documentRoot($parent->user ?? User::query()->findOrFail($parent->user_id), $domain),
            'php_version' => $parent->php_version,
            'port' => 80,
            'ssl_enabled' => true,
            'force_https' => true,
            'gzip_enabled' => true,
            'autossl' => true,
            'status' => ResourceStatus::Active,
            'owner' => $parent->owner,
        ]);

        $this->dns->ensure($website);

        return $website;
    }
}
