<?php

namespace App\Models;

use App\Enums\ResourceStatus;
use App\Enums\WebServerEngine;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $domain
 * @property WebServerEngine $engine
 * @property string $document_root
 * @property string $php_version
 * @property int $port
 * @property bool $ssl_enabled
 * @property bool $force_https
 * @property bool $gzip_enabled
 * @property ResourceStatus $status
 * @property int|null $user_id
 * @property int|null $parent_id
 * @property bool $autossl
 * @property string $backup_frequency
 * @property int $backup_keep
 * @property string|null $backup_target
 * @property bool $backup_mail
 * @property bool $backup_database
 * @property array<string, string>|null $php_settings
 * @property string|null $owner
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'parent_id',
    'autossl',
    'backup_frequency',
    'backup_keep',
    'backup_target',
    'backup_mail',
    'backup_database',
    'php_settings',
    'runtime',
    'runtime_version',
    'app_port',
    'app_root',
    'app_command',
    'env',
    'git_repo',
    'git_branch',
    'git_webhook_secret',
    'waf_enabled',
    'hotlink_protection',
    'dir_auth',
    'php_extensions',
    'ipv6',
    'dedicated_ip',
    'staging_of',
    'wp_auto_update',
    'cache_enabled',
    'hsts',
    'ocsp_stapling',
    'wildcard_ssl',
    'app_install_command',
    'app_build_command',
    'app_status',
    'admin_allow_ips',
    'modsecurity',
    'throttle_kbps',
    'preview_token',
    'maintenance_at',
    'maintenance_note',
    'maintenance_ips',
    'domain',
    'engine',
    'document_root',
    'php_version',
    'port',
    'ssl_enabled',
    'force_https',
    'gzip_enabled',
    'status',
    'owner',
    'notes',
])]
class Website extends Model
{
    use HasFactory, OwnedByUser;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'engine' => WebServerEngine::class,
            'status' => ResourceStatus::class,
            'port' => 'integer',
            'ssl_enabled' => 'boolean',
            'force_https' => 'boolean',
            'gzip_enabled' => 'boolean',
            'autossl' => 'boolean',
            'backup_keep' => 'integer',
            'backup_mail' => 'boolean',
            'backup_database' => 'boolean',
            'php_settings' => 'array',
            'app_port' => 'integer',
            'env' => 'array',
            'waf_enabled' => 'boolean',
            'hotlink_protection' => 'boolean',
            'dir_auth' => 'array',
            'php_extensions' => 'array',
            'wp_auto_update' => 'boolean',
            'cache_enabled' => 'boolean',
            'hsts' => 'boolean',
            'ocsp_stapling' => 'boolean',
            'wildcard_ssl' => 'boolean',
            'admin_allow_ips' => 'array',
            'modsecurity' => 'boolean',
            'throttle_kbps' => 'integer',
            'maintenance_at' => 'datetime',
            'maintenance_ips' => 'array',
        ];
    }

    public function configFilename(): string
    {
        return $this->domain.'.'.$this->engine->configExtension();
    }

    /**
     * @return HasOne<DnsZone, covariant $this>
     */
    public function dnsZone(): HasOne
    {
        return $this->hasOne(DnsZone::class);
    }

    /**
     * @return HasOne<SslCertificate, covariant $this>
     */
    public function sslCertificate(): HasOne
    {
        return $this->hasOne(SslCertificate::class);
    }

    /**
     * @return HasMany<AppInstall, covariant $this>
     */
    public function appInstalls(): HasMany
    {
        return $this->hasMany(AppInstall::class);
    }

    /**
     * @return HasMany<CronJob, covariant $this>
     */
    public function cronJobs(): HasMany
    {
        return $this->hasMany(CronJob::class);
    }

    /**
     * @return HasMany<Website, covariant $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsTo<Website, covariant $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return BelongsTo<Website, covariant $this>
     */
    public function stagingParent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'staging_of');
    }

    /**
     * @return HasMany<ResourceSample, covariant $this>
     */
    public function resourceSamples(): HasMany
    {
        return $this->hasMany(ResourceSample::class);
    }

    /**
     * @return HasMany<SiteMember, covariant $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(SiteMember::class);
    }

    /**
     * @return HasMany<WebsiteRedirect, covariant $this>
     */
    public function redirects(): HasMany
    {
        return $this->hasMany(WebsiteRedirect::class);
    }

    /**
     * @return HasMany<ErrorPage, covariant $this>
     */
    public function errorPages(): HasMany
    {
        return $this->hasMany(ErrorPage::class);
    }

    /**
     * @return HasMany<GitDeployment, covariant $this>
     */
    public function gitDeployments(): HasMany
    {
        return $this->hasMany(GitDeployment::class)->latest('id');
    }

    public function isStaging(): bool
    {
        return $this->staging_of !== null;
    }

    /**
     * A seat holder may work on the site the same way its owner can.
     */
    public function isVisibleTo(User $user): bool
    {
        if ($user->isAdmin() || (int) $this->user_id === $user->id) {
            return true;
        }

        if ($user->isReseller() && User::query()
            ->whereKey($this->user_id)
            ->where('parent_id', $user->id)
            ->exists()) {
            return true;
        }

        return SiteMember::query()
            ->where('website_id', $this->id)
            ->where('user_id', $user->id)
            ->exists();
    }
}
