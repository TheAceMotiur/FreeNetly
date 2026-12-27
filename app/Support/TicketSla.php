<?php

namespace App\Support;

use App\Models\Ticket;
use Illuminate\Support\Carbon;

/**
 * Reply time targets for support tickets, by priority.
 */
class TicketSla
{
    public const DEFAULTS = [
        'high' => 8,
        'normal' => 24,
        'low' => 48,
    ];

    public static function hours(string $priority): int
    {
        $priority = in_array($priority, Ticket::PRIORITIES, true) ? $priority : 'normal';
        $fallback = self::DEFAULTS[$priority];
        $raw = Settings::get('sla_hours_'.$priority, (string) $fallback);

        if ($raw === null || ! is_numeric($raw) || (int) $raw < 1) {
            return $fallback;
        }

        return min(720, (int) $raw);
    }

    public static function dueAt(string $priority, ?Carbon $from = null): Carbon
    {
        return ($from ?? now())->copy()->addHours(self::hours($priority));
    }
}
