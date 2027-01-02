<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A hosting package (plan) synced from the WHM / FreeNetly panel.
 * remote_id is the package name on WHM, or the package id on FreeNetly.
 * server_id is null for the default panel in Integrations, or the server id
 * when the package was synced from a server in Admin -> Servers.
 */
class WhmPackage extends Model
{
    protected $fillable = [
        'server_id',
        'remote_id',
        'name',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
