<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HostingAccount extends Model
{
    public const STATUSES = ['active', 'suspended'];

    protected $fillable = [
        'user_id',
        'server_id',
        'remote_id',
        'username',
        'domain',
        'email',
        'package',
        'ip',
        'theme',
        'disk_used',
        'disk_limit',
        'owner',
        'status',
        'suspended_at',
        'suspend_reason',
        'started_at',
        'last_synced_at',
        'usage_alert_level',
        'usage_alerted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'suspended_at' => 'datetime',
            'started_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'usage_alert_level' => 'integer',
            'usage_alerted_at' => 'datetime',
            'server_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function statusLabel(): string
    {
        return ucfirst($this->status);
    }

    /**
     * Disk use as a percent of the limit, or null when the limit is unknown.
     */
    public function diskPercent(): ?float
    {
        $used = self::toMegabytes($this->disk_used);
        $limit = self::toMegabytes($this->disk_limit);

        if ($used === null || $limit === null || $limit <= 0) {
            return null;
        }

        return round(min(999.0, $used / $limit * 100), 1);
    }

    /**
     * Read disk values like "512 M", "1.5 GB" or "0" as megabytes.
     */
    public static function toMegabytes(?string $value): ?float
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (! preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*([a-zA-Z]*)$/', $value, $matches)) {
            return null;
        }

        $amount = (float) $matches[1];
        $unit = strtolower($matches[2]);

        return match (true) {
            in_array($unit, ['', 'b', 'bytes'], true) => $amount / 1048576,
            in_array($unit, ['k', 'kb', 'kib'], true) => $amount / 1024,
            in_array($unit, ['m', 'mb', 'mib'], true) => $amount,
            in_array($unit, ['g', 'gb', 'gib'], true) => $amount * 1024,
            in_array($unit, ['t', 'tb', 'tib'], true) => $amount * 1024 * 1024,
            default => null,
        };
    }

    public function diskLabel(): ?string
    {
        if (! $this->disk_used && ! $this->disk_limit) {
            return null;
        }

        $used = $this->disk_used ?: '0 B';
        $limit = trim((string) $this->disk_limit);

        if ($limit === '' || preg_match('/^0+(?:\.0+)?\s*[a-zA-Z]*$/', $limit) === 1) {
            return $used;
        }

        return $used.' / '.$limit;
    }
}
