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
     * @param  array<string, array{old: string, new: string}>  $changes
     */
    public static function log(string $action, string $description, array $meta = [], array $changes = []): void
    {
        try {
            ActivityLog::create([
                'user_id' => auth()->id(),
                'action' => $action,
                'description' => mb_substr($description, 0, 500),
                'meta' => $meta ?: null,
                'changes' => $changes ?: null,
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Compare two value sets and return only the fields that changed.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return array<string, array{old: string, new: string}>
     */
    public static function changes(array $old, array $new): array
    {
        $out = [];

        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
            $before = self::text($old[$key] ?? null);
            $after = self::text($new[$key] ?? null);

            if ($before !== $after) {
                $out[(string) $key] = ['old' => $before, 'new' => $after];
            }
        }

        return $out;
    }

    private static function text(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        if (is_array($value)) {
            return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return (string) ($value ?? '');
    }
}
