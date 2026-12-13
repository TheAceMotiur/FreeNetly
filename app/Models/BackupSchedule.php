<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One row holds the backup plan of the server: how often a full backup is
 * made, at what time, how long the files stay, and when the last restore
 * test ran.
 */
class BackupSchedule extends Model
{
    protected $fillable = [
        'enabled', 'frequency', 'hour', 'minute', 'keep_days',
        'last_run_at', 'last_status', 'last_message',
        'drill_at', 'drill_ok', 'drill_message',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'hour' => 'integer',
            'minute' => 'integer',
            'keep_days' => 'integer',
            'last_run_at' => 'datetime',
            'drill_at' => 'datetime',
            'drill_ok' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::create([
            'keep_days' => (int) config('panel.backup_keep_days', 14),
        ]);
    }

    /**
     * The moment the next full backup is due.
     */
    public function nextRunAt(): ?Carbon
    {
        if (! $this->enabled) {
            return null;
        }

        $from = $this->last_run_at ?? now()->subDays(2);
        $next = $from->copy()->setTime($this->hour, $this->minute, 0);

        while ($next->lessThanOrEqualTo($from)) {
            $next = match ($this->frequency) {
                'hourly' => $next->addHour(),
                'weekly' => $next->addWeek(),
                default => $next->addDay(),
            };
        }

        return $next;
    }

    public function isDue(): bool
    {
        $next = $this->nextRunAt();

        return $next !== null && $next->lessThanOrEqualTo(now());
    }

    /**
     * A restore test runs about once a month.
     */
    public function drillDue(): bool
    {
        return $this->drill_at === null || $this->drill_at->lessThan(now()->subDays(30));
    }
}
