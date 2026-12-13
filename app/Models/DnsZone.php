<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['domain', 'ip', 'serial'])]
class DnsZone extends Model
{
    public const DOMAIN_REGEX = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/';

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
}
