<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HostingAccount extends Model
{
    public const STATUSES = ['active', 'suspended'];

    protected $fillable = [
        'user_id',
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
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function statusLabel(): string
    {
        return ucfirst($this->status);
    }

    public function diskLabel(): ?string
    {
        if (! $this->disk_used && ! $this->disk_limit) {
            return null;
        }

        $used = $this->disk_used ?: '0 B';
        $limit = trim((string) $this->disk_limit);

        if ($limit === '' || preg_match('/^0+(?:\.0+)?\s*[a-zA-Z]*$/', $limit) === 1) {
            $limit = 'Unlimited';
        }

        return $used.' / '.$limit;
    }
}
