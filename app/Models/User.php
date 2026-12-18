<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'username', 'system_username', 'password', 'must_change_password', 'password_changed_at', 'last_login_at', 'last_login_ip', 'role', 'package_id', 'domain', 'reseller_id', 'is_reseller', 'reseller_max_accounts', 'reseller_disk_mb', 'reseller_bandwidth_mb', 'suspended_at', 'two_factor_secret', 'two_factor_confirmed_at'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * A server login uses the server password, not a panel password.
     */
    public function isSystemUser(): bool
    {
        return filled($this->system_username);
    }

    public function loginName(): string
    {
        return $this->system_username ?: ($this->username ?: (string) $this->email);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(HostingPackage::class, 'package_id');
    }

    public function websites(): HasMany
    {
        return $this->hasMany(Website::class);
    }

    public function databases(): HasMany
    {
        return $this->hasMany(ManagedDatabase::class);
    }

    public function ftpAccounts(): HasMany
    {
        return $this->hasMany(FtpAccount::class);
    }

    public function parkedDomains(): HasMany
    {
        return $this->hasMany(ParkedDomain::class);
    }

    public function subdomains(): HasMany
    {
        return $this->hasMany(Subdomain::class);
    }

    public function mailboxes(): HasMany
    {
        return $this->hasMany(Mailbox::class);
    }

    public function mailAliases(): HasMany
    {
        return $this->hasMany(MailAlias::class);
    }

    /**
     * A reseller owns other accounts and has its own limits.
     */
    public function isReseller(): bool
    {
        return (bool) $this->is_reseller;
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reseller_id');
    }

    public function subAccounts(): HasMany
    {
        return $this->hasMany(self::class, 'reseller_id');
    }

    /**
     * Disk space of the packages of the accounts this reseller made.
     */
    public function resellerDiskUsedMb(): int
    {
        return (int) $this->subAccounts()->with('package')->get()
            ->sum(fn (self $account) => $account->package?->disk_mb ?? 0);
    }

    /**
     * Bandwidth of the packages of the accounts this reseller made.
     */
    public function resellerBandwidthUsedMb(): int
    {
        return (int) $this->subAccounts()->with('package')->get()
            ->sum(fn (self $account) => $account->package?->bandwidth_mb ?? 0);
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * A hosting account is a user with a package and a primary domain.
     */
    public function isAccount(): bool
    {
        return $this->package_id !== null && filled($this->domain);
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'is_reseller' => 'boolean',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }
}
