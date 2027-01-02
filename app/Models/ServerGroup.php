<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A group of hosting servers. Plans can point at a group, and the group can
 * have its own account quota. New accounts go to the server in the group with
 * the most free room.
 */
class ServerGroup extends Model
{
    protected $fillable = [
        'name',
        'description',
        'max_accounts',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_accounts' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function servers(): HasMany
    {
        return $this->hasMany(Server::class);
    }

    public function plans(): HasMany
    {
        return $this->hasMany(HostingPlan::class);
    }

    /**
     * Active hosting accounts on every server in this group.
     */
    public function usedAccounts(): int
    {
        $ids = $this->servers()->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        return HostingAccount::whereIn('server_id', $ids)->where('status', 'active')->count();
    }

    public function hasQuota(): bool
    {
        return $this->max_accounts !== null && $this->max_accounts > 0;
    }

    public function remainingAccounts(): ?int
    {
        if (! $this->hasQuota()) {
            return null;
        }

        return max(0, $this->max_accounts - $this->usedAccounts());
    }

    public function isFull(): bool
    {
        return $this->hasQuota() && $this->usedAccounts() >= $this->max_accounts;
    }

    public function quotaLabel(): string
    {
        if (! $this->hasQuota()) {
            return 'No limit';
        }

        return $this->usedAccounts().' / '.$this->max_accounts.' accounts';
    }
}
