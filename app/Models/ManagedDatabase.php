<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'username', 'user_id'])]
class ManagedDatabase extends Model
{
    protected $table = 'managed_databases';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
