<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['driver', 'bucket', 'region', 'endpoint', 'access_key', 'secret_key', 'path', 'enabled', 'last_status', 'last_message', 'last_run_at'])]
#[Hidden(['secret_key'])]
class BackupRemoteTarget extends Model
{
    protected function casts(): array
    {
        return [
            'secret_key' => 'encrypted',
            'enabled' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public static function current(): ?self
    {
        return static::query()->latest('id')->first();
    }
}
