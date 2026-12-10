<?php

namespace App\Models;

use Database\Factories\ServerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A machine that hosts accounts. One server is the default, so a new account
 * always lands somewhere.
 *
 * @property int $id
 * @property string $name
 * @property string $hostname
 * @property string|null $ip
 * @property int|null $max_accounts
 * @property string|null $notes
 * @property bool $is_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'hostname', 'ip', 'max_accounts', 'notes', 'is_default', 'roles', 'last_seen_at', 'capacity', 'worker_installed_at'])]
class Server extends Model
{
    /** @use HasFactory<ServerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_accounts' => 'integer',
            'is_default' => 'boolean',
            'roles' => 'array',
            'capacity' => 'array',
            'last_seen_at' => 'datetime',
            'worker_installed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<User, covariant $this>
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public static function default(): ?self
    {
        return self::query()->where('is_default', true)->orderBy('id')->first()
            ?? self::query()->orderBy('id')->first();
    }

    public function used(): int
    {
        return $this->accounts()->count();
    }

    public function isFull(): bool
    {
        return $this->max_accounts !== null && $this->used() >= $this->max_accounts;
    }

    /**
     * @return array<int, string>
     */
    public function roleList(): array
    {
        return $this->roles ?? ['web', 'database', 'mail', 'dns'];
    }
}
