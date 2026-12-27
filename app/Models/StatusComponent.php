<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatusComponent extends Model
{
    public const STATUSES = [
        'operational' => 'Operational',
        'degraded' => 'Degraded performance',
        'maintenance' => 'Planned maintenance',
        'outage' => 'Major outage',
    ];

    protected $fillable = [
        'name',
        'slug',
        'description',
        'status',
        'sort_order',
    ];

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function badgeClass(): string
    {
        return match ($this->status) {
            'operational' => 'badge-active',
            'degraded', 'maintenance' => 'badge-pending',
            default => 'badge-cancelled',
        };
    }
}
