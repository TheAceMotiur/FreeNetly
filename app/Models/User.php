<?php

namespace App\Models;

use App\Mail\AdminLoginCode;
use App\Support\TwoFactor;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_LABELS = [
        'customer' => 'Customer',
        'support' => 'Support',
        'billing' => 'Billing',
        'admin' => 'Administrator',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'password',
        'is_admin',
        'role',
        'two_factor_code',
        'two_factor_expires_at',
        'two_factor_login',
        'two_factor_secret',
        'two_factor_confirmed_at',
        'two_factor_backup_codes',
        'credit_balance',
        'deletion_requested_at',
        'anonymized_at',
        'last_login_at',
        'last_login_ip',
        'referral_code',
        'referred_by',
        'referral_rewarded_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_code',
        'two_factor_secret',
        'two_factor_backup_codes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'two_factor_expires_at' => 'datetime',
            'two_factor_login' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_backup_codes' => 'array',
            'credit_balance' => 'decimal:2',
            'deletion_requested_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'last_login_at' => 'datetime',
            'referral_rewarded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (blank($user->referral_code)) {
                $user->referral_code = self::newReferralCode();
            }

            if (blank($user->role)) {
                $user->role = $user->is_admin ? 'admin' : 'customer';
            }
        });

        static::updating(function (User $user) {
            if ($user->isDirty('is_admin')) {
                $user->role = $user->is_admin ? 'admin' : 'customer';
            } elseif ($user->isDirty('role')) {
                $user->is_admin = $user->role === 'admin';
            }
        });
    }

    public static function newReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (self::where('referral_code', $code)->exists());

        return $code;
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(ApiKey::class);
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin || $this->role === 'admin';
    }

    public function isStaff(): bool
    {
        return $this->isAdmin() || in_array($this->role, ['support', 'billing'], true);
    }

    public function roleName(): string
    {
        return $this->isAdmin() ? 'admin' : ($this->role ?: 'customer');
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->roleName()] ?? 'Customer';
    }

    /**
     * Send a 6-digit code to the user's email. Needed for admin and staff login.
     */
    public function sendLoginCode(): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $this->forceFill([
            'two_factor_code' => Hash::make($code),
            'two_factor_expires_at' => now()->addMinutes(10),
        ])->save();

        try {
            Mail::to($this->email)->send(new AdminLoginCode($code, $this->name));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function verifyLoginCode(string $code): bool
    {
        if (! $this->two_factor_code || ! $this->two_factor_expires_at || $this->two_factor_expires_at->isPast()) {
            return false;
        }

        return Hash::check($code, $this->two_factor_code);
    }

    public function clearLoginCode(): void
    {
        $this->forceFill(['two_factor_code' => null, 'two_factor_expires_at' => null])->save();
    }

    /**
     * True when the user set up an authenticator app (TOTP).
     */
    public function hasTotp(): bool
    {
        return filled($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Check a code from an authenticator app, or a backup code. A used backup
     * code is removed so it works only one time.
     */
    public function verifySecondFactor(string $code): bool
    {
        $code = trim($code);

        if ($this->hasTotp() && TwoFactor::verify((string) $this->two_factor_secret, $code)) {
            return true;
        }

        return $this->consumeBackupCode($code);
    }

    /**
     * Check a backup code and remove it when it matches.
     */
    public function consumeBackupCode(string $code): bool
    {
        $key = TwoFactor::normalizeBackupCode($code);

        if ($key === '') {
            return false;
        }

        $codes = $this->two_factor_backup_codes ?? [];
        $remaining = [];
        $matched = false;

        foreach ((array) $codes as $stored) {
            if (! $matched && is_string($stored) && hash_equals($stored, TwoFactor::hashBackupCode($key))) {
                $matched = true;

                continue;
            }

            $remaining[] = $stored;
        }

        if ($matched) {
            $this->forceFill(['two_factor_backup_codes' => $remaining])->save();
        }

        return $matched;
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    public function refundRequests(): HasMany
    {
        return $this->hasMany(RefundRequest::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function hostingAccounts(): HasMany
    {
        return $this->hasMany(HostingAccount::class);
    }
}
