<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One API token. The plain text is shown once, when it is created, and only the
 * SHA-256 hash is stored.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $token
 * @property array<int, string> $abilities
 * @property Carbon|null $last_used_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'name', 'token', 'abilities', 'scopes', 'allowed_ips', 'last_used_at', 'expires_at', 'sandbox'])]
class ApiToken extends Model
{
    public const READ_ACCOUNTS = 'accounts:read';

    public const WRITE_ACCOUNTS = 'accounts:write';

    /**
     * The WHM-compatible endpoints under /json-api, for WHMCS.
     */
    public const WHM = 'whm';

    /**
     * @var array<int, string>
     */
    public const ABILITIES = [self::READ_ACCOUNTS, self::WRITE_ACCOUNTS, self::WHM];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'scopes' => 'array',
            'allowed_ips' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'sandbox' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, covariant $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  array<int, string>  $abilities
     * @param  array<int, string>  $allowedIps
     * @param  array<int, string>  $scopes
     * @return array{token: self, plain: string}
     */
    public static function issue(User $user, string $name, array $abilities, ?CarbonInterface $expiresAt = null, array $allowedIps = [], bool $sandbox = false, array $scopes = []): array
    {
        $plain = Str::random(48);

        $token = self::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'token' => hash('sha256', $plain),
            'abilities' => array_values(array_unique($abilities)),
            'scopes' => $scopes === [] ? null : array_values(array_unique($scopes)),
            'allowed_ips' => $allowedIps === [] ? null : array_values($allowedIps),
            'expires_at' => $expiresAt,
            'sandbox' => $sandbox,
        ]);

        return ['token' => $token, 'plain' => $plain];
    }

    public static function findPlain(string $plain): ?self
    {
        if ($plain === '') {
            return null;
        }

        return self::query()->where('token', hash('sha256', $plain))->first();
    }

    public function allows(string $ability): bool
    {
        $abilities = $this->abilities ?? [];

        return in_array('*', $abilities, true) || in_array($ability, $abilities, true);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * An empty list means any address. Entries are exact IPs or IPv4 CIDR blocks.
     */
    public function permitsIp(?string $ip): bool
    {
        $allowed = $this->allowed_ips ?? [];

        if ($allowed === [] || $ip === null || $ip === '') {
            return $allowed === [];
        }

        foreach ($allowed as $rule) {
            $rule = trim((string) $rule);

            if ($rule === $ip) {
                return true;
            }

            if (str_contains($rule, '/') && $this->inCidr($ip, $rule)) {
                return true;
            }
        }

        return false;
    }

    private function inCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr, 2);

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false
            || filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }

        $bits = (int) $bits;

        if ($bits < 0 || $bits > 32) {
            return false;
        }

        $mask = $bits === 0 ? 0 : (0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF;

        return (ip2long($ip) & $mask) === (ip2long($subnet) & $mask);
    }

    /**
     * Scopes narrow what a token may touch, on top of its abilities. An empty
     * list means the abilities alone decide.
     *
     * @param  array<int, string>  $scopes
     */
    public function hasScope(array $scopes): bool
    {
        $own = $this->scopes ?? [];

        if ($own === []) {
            return true;
        }

        foreach ($scopes as $scope) {
            if (in_array('*', $own, true) || in_array($scope, $own, true)) {
                return true;
            }
        }

        return false;
    }

    public function abilityLabels(): string
    {
        return implode(', ', $this->abilities ?? []);
    }
}
