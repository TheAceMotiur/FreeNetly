<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'username', 'user_id'])]
class ManagedDatabase extends Model
{
    protected $table = 'managed_databases';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function remoteHosts(): HasMany
    {
        return $this->hasMany(DatabaseRemoteHost::class, 'managed_database_id');
    }

    public function backups(): HasMany
    {
        return $this->hasMany(DatabaseBackup::class, 'managed_database_id');
    }
}
