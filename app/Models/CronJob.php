<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['website_id', 'user_id', 'schedule', 'command', 'enabled', 'last_run_at', 'last_exit_code', 'last_output'])]
class CronJob extends Model
{
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'last_run_at' => 'datetime',
            'last_exit_code' => 'integer',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Cron runs the command as this Linux user.
     */
    public function runAs(): string
    {
        return $this->website?->system_user ?: 'www-data';
    }
}
