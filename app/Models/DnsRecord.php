<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $dns_zone_id
 * @property string $name
 * @property string $type
 * @property string $content
 * @property int $ttl
 * @property int|null $priority
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['dns_zone_id', 'name', 'type', 'content', 'ttl', 'priority'])]
class DnsRecord extends Model
{
    /**
     * @var array<int, string>
     */
    public const TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SRV', 'CAA'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ttl' => 'integer',
            'priority' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<DnsZone, covariant $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(DnsZone::class, 'dns_zone_id');
    }

    public function qualifiedName(): string
    {
        $zone = $this->zone?->domain ?? '';

        if ($this->name === '@' || $this->name === '') {
            return $zone;
        }

        return $this->name.'.'.$zone;
    }
}
