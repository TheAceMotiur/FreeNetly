<?php

namespace App\Services;

use App\Models\ActivityLog;

/**
 * Writes one line for each change an admin makes.
 */
class Audit
{
    public static function log(string $action, string $description): void
    {
        ActivityLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'description' => $description,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
