<?php

namespace App\Models;

use App\Services\FreeNetlyClient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One hosting server (a FreeNetly panel or a WHM / cPanel server).
 * New accounts are placed on active servers that still have quota.
 */
class Server extends Model
{
    protected $fillable = [
        'server_group_id',
        'name',
        'driver',
        'base_url',
        'username',
        'password',
        'token',
        'insecure',
        'is_active',
        'priority',
        'max_accounts',
        'notes',
        'last_checked_at',
        'last_check_ok',
        'last_check_message',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['password', 'token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'token' => 'encrypted',
            'insecure' => 'boolean',
            'is_active' => 'boolean',
            'priority' => 'integer',
            'max_accounts' => 'integer',
            'last_checked_at' => 'datetime',
            'last_check_ok' => 'boolean',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ServerGroup::class, 'server_group_id');
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(HostingAccount::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(WhmPackage::class);
    }

    public function client(): FreeNetlyClient
    {
        return FreeNetlyClient::forServer($this);
    }

    public function usedAccounts(): int
    {
        return HostingAccount::where('server_id', $this->id)->where('status', 'active')->count();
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
