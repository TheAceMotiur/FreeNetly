<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['domain', 'ip', 'serial', 'dnssec_enabled', 'dnssec_ds', 'dnssec_checked_at'])]
class DnsZone extends Model
{
    public const DOMAIN_REGEX = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/i';

    protected function casts(): array
    {
        return [
            'dnssec_enabled' => 'boolean',
            'dnssec_checked_at' => 'datetime',
        ];
    }

    public function records(): HasMany
    {
        return $this->hasMany(DnsRecord::class)->orderBy('name')->orderBy('type');
    }

    /**
     * The two nameservers this server publishes for the zone.
     *
     * @return array<int, string>
     */
    public function nameservers(): array
    {
        return ['ns1.'.$this->domain, 'ns2.'.$this->domain];
    }

    /**
     * The zone is linked to a website or parked domain of this user.
     */
    public function isOwnedBy(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return Website::where('user_id', $user->id)->where('domain', $this->domain)->exists()
            || ParkedDomain::where('user_id', $user->id)->where('domain', $this->domain)->exists();
    }
}
