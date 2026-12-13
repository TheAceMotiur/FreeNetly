<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['dns_zone_id', 'name', 'type', 'content', 'ttl', 'priority'])]
class DnsRecord extends Model
{
    public function zone(): BelongsTo
    {
        return $this->belongsTo(DnsZone::class, 'dns_zone_id');
    }

    /**
     * The owner name as it appears in the zone file.
     */
    public function owner(): string
    {
        return $this->name === '@' ? '@' : $this->name;
    }

    /**
     * A target name needs a final dot, or BIND adds the zone origin.
     */
    public function target(): string
    {
        $content = str_ends_with($this->content, '.') ? $this->content : $this->content.'.';

        return $content === '.' ? '@' : $content;
    }
}
