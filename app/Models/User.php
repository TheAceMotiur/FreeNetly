<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $username
 * @property string|null $home_directory
 * @property Carbon|null $system_user_at
 * @property int|null $parent_id
 * @property int|null $max_accounts
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property UserRole $role
 * @property int|null $plan_id
 * @property Carbon|null $suspended_at
 * @property Carbon|null $last_login_at
 * @property int|null $max_websites
 * @property int|null $max_databases
 * @property int|null $max_mailboxes
 * @property int|null $max_ftp_accounts
 * @property int|null $max_disk_mb
 * @property int|null $max_bandwidth_mb
 * @property int|null $max_inodes
 * @property int|null $server_id
 * @property string|null $login_ips
 * @property bool $notify_limits
 * @property bool $notify_ssl
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $winback_sent_at
 * @property Carbon|null $limit_notice_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name',
    'email',
    'username',
    'home_directory',
    'system_user_at',
    'password',
    'role',
    'plan_id',
    'parent_id',
    'max_accounts',
    'suspended_at',
    'last_login_at',
    'max_websites',
    'max_databases',
    'max_mailboxes',
    'max_ftp_accounts',
    'max_disk_mb',
    'max_bandwidth_mb',
    'max_inodes',
    'server_id',
    'login_ips',
    'notify_limits',
    'notify_ssl',
    'trial_ends_at',
    'winback_sent_at',
    'limit_notice_at',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'two_factor_confirmed_at',
    'company_name',
    'support_email',
    'brand_color',
    'brand_logo',
    'panel_domain',
    'ns1',
    'ns2',
    'shell_enabled',
    'cancel_at',
    'max_cpu_percent',
    'max_memory_mb',
    'max_processes',
])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Matches the column default, so a new model has its role before it is saved.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'user',
    ];

    /**
     * Every account gets a login name, like a cPanel user.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (blank($user->username)) {
                $user->username = self::makeUsername((string) $user->email);
            }
        });
    }

    /**
     * A short, unique login name from an e-mail address.
     */
    public static function makeUsername(string $email): string
    {
        $local = strstr($email, '@', true);
        $base = substr(preg_replace('/[^a-z0-9]/', '', strtolower($local === false ? 'user' : $local)) ?: 'user', 0, 14);

        if (preg_match('/^[a-z]/', $base) !== 1) {
            $base = 'u'.$base;
        }

        $candidate = $base;
        $suffix = 1;

        while (self::query()->where('username', $candidate)->exists()) {
            $candidate = substr($base, 0, 12).$suffix;
            $suffix++;
        }

        return $candidate;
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
            'system_user_at' => 'datetime',
            'suspended_at' => 'datetime',
            'last_login_at' => 'datetime',
            'limit_notice_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'winback_sent_at' => 'datetime',
            'notify_limits' => 'boolean',
            'notify_ssl' => 'boolean',
            'role' => UserRole::class,
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'shell_enabled' => 'boolean',
            'cancel_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<SshKey, covariant $this>
     */
    public function sshKeys(): HasMany
    {
        return $this->hasMany(SshKey::class);
    }

    /**
     * @return BelongsTo<Plan, covariant $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return HasMany<LoginEvent, covariant $this>
     */
    public function loginEvents(): HasMany
    {
        return $this->hasMany(LoginEvent::class);
    }

    /**
     * @return HasMany<Website, covariant $this>
     */
    public function websites(): HasMany
    {
        return $this->hasMany(Website::class);
    }

    /**
     * @return HasMany<DatabaseInstance, covariant $this>
     */
    public function databases(): HasMany
    {
        return $this->hasMany(DatabaseInstance::class);
    }

    /**
     * @return HasMany<MailAccount, covariant $this>
     */
    public function mailAccounts(): HasMany
    {
        return $this->hasMany(MailAccount::class);
    }

    /**
     * @return HasMany<FtpAccount, covariant $this>
     */
    public function ftpAccounts(): HasMany
    {
        return $this->hasMany(FtpAccount::class);
    }

    /**
     * @return BelongsTo<Server, covariant $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /**
     * @return BelongsTo<User, covariant $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<User, covariant $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<ApiToken, covariant $this>
     */
    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * An administrator works as the server user. Every other account gets its
     * own Linux user, like a cPanel account.
     */
    public function isHostingAccount(): bool
    {
        return ! $this->isAdmin() && filled($this->username);
    }

    /**
     * The home folder of the account before the Linux user exists.
     */
    public function homePath(): string
    {
        if (filled($this->home_directory)) {
            return rtrim((string) $this->home_directory, '/');
        }

        return $this->isHostingAccount() ? '/home/'.$this->username : '/var/www';
    }

    public function isReseller(): bool
    {
        return $this->role === UserRole::Reseller;
    }

    public function canCreateClients(): bool
    {
        return $this->isAdmin() || $this->isReseller();
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function roleLabel(): string
    {
        return ($this->role ?? UserRole::User)->label();
    }

    public function planName(): ?string
    {
        return $this->plan?->name;
    }

    /**
     * The ids whose resources this account may see: itself plus its clients.
     *
     * @return array<int, int>
     */
    public function visibleOwnerIds(): array
    {
        if (! $this->isReseller()) {
            return [$this->id];
        }

        return [$this->id, ...$this->clients()->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all()];
    }

    /**
     * @return array<int, string>
     */
    public function loginIpList(): array
    {
        return array_values(array_filter(array_map(
            static fn (string $ip): string => trim($ip),
            explode(',', (string) $this->login_ips),
        )));
    }

    public function clientQuota(): int
    {
        return (int) ($this->max_accounts ?? config('panel.limits.reseller_accounts', 25));
    }

    /**
     * @return HasMany<CronJob, covariant $this>
     */
    public function cronJobs(): HasMany
    {
        return $this->hasMany(CronJob::class);
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * White-label details a reseller sets for its own client area.
     *
     * @return array{company: string, support_email: string|null, brand_color: string, panel_domain: string|null}
     */
    public function branding(): array
    {
        return [
            'company' => $this->company_name ?: (string) config('panel.name', 'FreeNetly'),
            'support_email' => $this->support_email,
            'brand_color' => $this->brand_color ?: '#0f766e',
            'panel_domain' => $this->panel_domain,
        ];
    }
}
