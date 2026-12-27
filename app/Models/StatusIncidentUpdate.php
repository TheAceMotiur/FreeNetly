<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatusIncidentUpdate extends Model
{
    protected $fillable = [
        'status_incident_id',
        'status',
        'body',
    ];

    public function incident(): BelongsTo
    {
        return $this->belongsTo(StatusIncident::class, 'status_incident_id');
    }

    public function statusLabel(): string
    {
        return StatusIncident::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
