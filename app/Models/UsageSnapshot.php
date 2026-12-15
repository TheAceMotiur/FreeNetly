<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'day', 'disk_mb', 'bandwidth_mb'])]
class UsageSnapshot extends Model
{
    protected function casts(): array
    {
        return [
            'day' => 'date',
            'disk_mb' => 'integer',
            'bandwidth_mb' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
