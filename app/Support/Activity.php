<?php

namespace App\Support;

use App\Models\ActivityLog;
use Throwable;

class Activity
{
    /**
     * Record an admin action. Failures are reported and never block the action.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function log(string $action, string $description, array $meta = []): void
    {
        try {
            ActivityLog::create([
                'user_id' => auth()->id(),
                'action' => $action,
                'description' => mb_substr($description, 0, 500),
                'meta' => $meta ?: null,
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
