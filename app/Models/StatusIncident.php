<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StatusIncident extends Model
{
    public const STATUSES = [
        'investigating' => 'Investigating',
        'identified' => 'Identified',
        'monitoring' => 'Monitoring',
        'resolved' => 'Resolved',
    ];

    public const SEVERITIES = [
        'minor' => 'Minor',
        'major' => 'Major',
        'critical' => 'Critical',
    ];

    protected $fillable = [
        'title',
        'body',
        'severity',
        'status',
        'components',
        'started_at',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'components' => 'array',
            'started_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function updates(): HasMany
    {
        return $this->hasMany(StatusIncidentUpdate::class, 'status_incident_id')->orderBy('id');
    }

    public function isResolved(): bool
    {
        return $this->status === 'resolved';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function severityLabel(): string
    {
        return self::SEVERITIES[$this->severity] ?? ucfirst($this->severity);
    }

    /**
     * Names of the services marked as affected on this incident.
     *
     * @return list<string>
     */
    public function componentNames(): array
    {
        $ids = array_map('intval', (array) ($this->components ?? []));

        if ($ids === []) {
            return [];
        }

        return StatusComponent::whereIn('id', $ids)->orderBy('sort_order')->pluck('name')->all();
    }
}
