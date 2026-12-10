<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $website_id
 * @property string $domain
 * @property string|null $nameserver1
 * @property string|null $nameserver2
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['website_id', 'domain', 'nameserver1', 'nameserver2', 'dnssec', 'axfr_allow', 'template', 'signed_at', 'dkim_selector', 'secondary_ips', 'dnssec_ds', 'ttl'])]
class DnsZone extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dnssec' => 'boolean',
            'axfr_allow' => 'array',
            'secondary_ips' => 'array',
            'dnssec_ds' => 'array',
            'signed_at' => 'datetime',
            'ttl' => 'integer',
        ];
    }

    /**
     * @return HasMany<DnsRecord, covariant $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(DnsRecord::class)->orderBy('type')->orderBy('name');
    }

    /**
     * @return BelongsTo<Website, covariant $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
