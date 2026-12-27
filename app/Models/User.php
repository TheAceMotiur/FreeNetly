<?php

namespace App\Models;

use App\Mail\AdminLoginCode;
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
