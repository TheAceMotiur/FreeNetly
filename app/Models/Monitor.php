<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Monitor extends Model
{
    public const STATUSES = [
        'unknown' => 'Not checked yet',
        'up' => 'Up',
        'down' => 'Down',
    ];

    protected $fillable = [
        'name',
        'url',
        'component_id',
        'is_active',
        'status',
        'last_checked_at',
        'last_status_code',
        'last_error',
        'last_response_ms',
        'consecutive_failures',
        'incident_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_checked_at' => 'datetime',
            'last_status_code' => 'integer',
            'last_response_ms' => 'integer',
            'consecutive_failures' => 'integer',
        ];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(StatusComponent::class);
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(StatusIncident::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function badgeClass(): string
    {
        return match ($this->status) {
            'up' => 'badge-active',
            'down' => 'badge-cancelled',
            default => 'badge',
        };
    }
}
