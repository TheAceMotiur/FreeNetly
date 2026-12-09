<?php

namespace App\Models;

use App\Enums\ResourceStatus;
use App\Enums\WebServerEngine;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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
    'php_settings',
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
            'php_settings' => 'array',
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
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Website, covariant $this>
     */
    public function parent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }
}
