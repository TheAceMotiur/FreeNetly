<?php

namespace App\Services;

use App\Models\DatabaseInstance;
use App\Models\FtpAccount;
use App\Models\MailAccount;
use App\Models\Plan;
use App\Models\UsageSnapshot;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * One place that answers "how much may this account use, and how much is used".
 *
 * The account column wins, then its plan, then config('panel.limits'). A null
 * limit falls through, so an administrator can change one account without
 * changing the whole server.
 */
class AccountLimits
{
    /**
     * The limit keys the panel understands, with their user column.
     *
     * @var array<string, string>
     */
    public const COLUMNS = [
        'websites' => 'max_websites',
        'databases' => 'max_databases',
        'mailboxes' => 'max_mailboxes',
        'ftp_accounts' => 'max_ftp_accounts',
        'disk_mb' => 'max_disk_mb',
        'bandwidth_mb' => 'max_bandwidth_mb',
        'inodes' => 'max_inodes',
    ];

    /**
     * Older config names, kept so existing installs keep their defaults.
     *
     * @var array<string, string>
     */
    private const CONFIG_KEYS = [
        'mailboxes' => 'emails',
    ];

    public const KEYS = ['websites', 'databases', 'mailboxes', 'ftp_accounts', 'disk_mb', 'bandwidth_mb', 'inodes'];

    public function __construct(private readonly DiskUsage $disk) {}

    public function limit(User $user, string $key): int
    {
        $column = self::COLUMNS[$key] ?? null;
        $own = $column === null ? null : $user->getAttribute($column);
        $plan = $user->plan?->limitFor($key);
        $configKey = self::CONFIG_KEYS[$key] ?? $key;

        return (int) ($own ?? $plan ?? config('panel.limits.'.$configKey, 0));
    }

    public function used(User $user, string $key): int
    {
        return match ($key) {
            'websites' => $this->query($user, Website::class)->count(),
            'databases' => $this->query($user, DatabaseInstance::class)->count(),
            'mailboxes' => $this->query($user, MailAccount::class)->where('forwarder', false)->count(),
            'ftp_accounts' => $this->query($user, FtpAccount::class)->count(),
            'disk_mb' => $this->disk->forUser($user),
            'bandwidth_mb' => $this->bandwidthThisMonth($user),
            'inodes' => $this->disk->inodesForUser($user),
            default => 0,
        };
    }

    public function remains(User $user, string $key): int
    {
        return max(0, $this->limit($user, $key) - $this->used($user, $key));
    }

    public function allows(User $user, string $key): bool
    {
        return $user->isAdmin() || $this->remains($user, $key) > 0;
    }

    /**
     * Stop a create when the account is full. Administrators are never blocked.
     */
    public function ensure(User $user, string $key, string $field, string $message): void
    {
        if (! $this->allows($user, $key)) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /**
     * Traffic in the current month. Each daily row holds the traffic of that
     * day, so the sum is the month so far.
     */
    public function bandwidthThisMonth(User $user): int
    {
        return (int) $this->query($user, UsageSnapshot::class)
            ->where('captured_on', '>=', now()->startOfMonth()->toDateString())
            ->sum('bandwidth_mb');
    }

    /**
     * Stop a create when the account has no disk space left.
     */
    public function ensureDisk(User $user, string $field): void
    {
        if ($user->isAdmin() || $this->used($user, 'disk_mb') < $this->limit($user, 'disk_mb')) {
            return;
        }

        throw ValidationException::withMessages([
            $field => 'This account is at its disk limit of '.$this->limit($user, 'disk_mb').' MB. Remove files or ask the administrator for more.',
        ]);
    }

    public function percent(User $user, string $key): int
    {
        return $this->row($user, $key)['percent'];
    }

    /**
     * ok, warning (80% or more) or full (no room left).
     */
    public function state(User $user, string $key): string
    {
        return $this->row($user, $key)['state'];
    }

    /**
     * One limit with its use, so a page can draw a meter without more queries.
     *
     * @return array{used: int, limit: int, percent: int, state: string}
     */
    public function row(User $user, string $key): array
    {
        $limit = $this->limit($user, $key);
        $used = $this->used($user, $key);
        $percent = $limit <= 0 ? ($used > 0 ? 100 : 0) : (int) min(100, round(($used / $limit) * 100));

        return [
            'used' => $used,
            'limit' => $limit,
            'percent' => $percent,
            'state' => match (true) {
                $percent >= 100 => 'full',
                $percent >= 80 => 'warning',
                default => 'ok',
            },
        ];
    }

    /**
     * @return array<string, array{used: int, limit: int, percent: int, state: string}>
     */
    public function summary(User $user): array
    {
        $summary = [];

        foreach (self::KEYS as $key) {
            $summary[$key] = $this->row($user, $key);
        }

        return $summary;
    }

    /**
     * @return array<string, int|null>
     */
    public function planDefaults(?Plan $plan): array
    {
        $defaults = [];

        foreach (self::KEYS as $key) {
            $defaults[$key] = $plan?->limitFor($key);
        }

        return $defaults;
    }

    /**
     * @param  class-string<Website|DatabaseInstance|MailAccount|FtpAccount>  $model
     * @return Builder<*>
     */
    private function query(User $user, string $model): Builder
    {
        $query = $model::query();

        if (! $user->isAdmin()) {
            $query->where('user_id', $user->id);
        }

        return $query;
    }
}
