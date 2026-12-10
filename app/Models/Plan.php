<?php

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A named set of limits an administrator assigns to accounts.
 *
 * @property int $id
 * @property string $name
 * @property string|null $notes
 * @property int|null $max_websites
 * @property int|null $max_databases
 * @property int|null $max_mailboxes
 * @property int|null $max_ftp_accounts
 * @property int|null $max_disk_mb
 * @property int|null $max_bandwidth_mb
 * @property int|null $max_inodes
 * @property int $price_cents
 * @property array<int, array<string, mixed>>|null $dns_template
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name',
    'notes',
    'max_websites',
    'max_databases',
    'max_mailboxes',
    'max_ftp_accounts',
    'max_disk_mb',
    'max_bandwidth_mb',
    'max_inodes',
    'price_cents',
    'dns_template',
    'is_reseller',
    'owner_id',
    'max_accounts',
])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    /**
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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_websites' => 'integer',
            'max_databases' => 'integer',
            'max_mailboxes' => 'integer',
            'max_ftp_accounts' => 'integer',
            'max_disk_mb' => 'integer',
            'max_bandwidth_mb' => 'integer',
            'max_inodes' => 'integer',
            'price_cents' => 'integer',
            'dns_template' => 'array',
            'is_reseller' => 'boolean',
            'owner_id' => 'integer',
            'max_accounts' => 'integer',
        ];
    }

    /**
     * @return HasMany<User, covariant $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner_id === null ? $user->isAdmin() : $this->owner_id === $user->id;
    }

    public function limitFor(string $key): ?int
    {
        $column = self::COLUMNS[$key] ?? null;

        return $column === null ? null : $this->getAttribute($column);
    }

    public function isResellerPlan(): bool
    {
        return (bool) $this->is_reseller;
    }

    /**
     * The DNS records a new site of this plan starts with.
     *
     * @return array<int, array<string, mixed>>
     */
    public function dnsTemplate(): array
    {
        $rows = $this->dns_template;

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }
}
