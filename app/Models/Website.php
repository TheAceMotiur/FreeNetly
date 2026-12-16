<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'domain', 'document_root', 'system_user', 'php_version', 'https', 'force_https', 'user_id',
    'staging_source_id', 'staging_database', 'source_database', 'last_push_backup',
    'last_push_db_dump', 'last_push_at', 'php_memory_mb', 'php_max_execution',
    'php_upload_mb', 'php_max_children', 'php_extensions', 'bandwidth_blocked_at',
    'waf_enabled', 'last_scan_at', 'last_scan_ok', 'last_scan_result',
    'git_repo', 'git_branch', 'git_folder', 'git_deployed_at', 'git_commit',
])]
class Website extends Model
{
    public const DOMAIN_REGEX = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/i';

    protected function casts(): array
    {
        return [
            'https' => 'boolean',
            'force_https' => 'boolean',
            'waf_enabled' => 'boolean',
            'last_scan_ok' => 'boolean',
            'last_scan_at' => 'datetime',
            'bandwidth_blocked_at' => 'datetime',
            'last_push_at' => 'datetime',
            'git_deployed_at' => 'datetime',
            'php_memory_mb' => 'integer',
            'php_max_execution' => 'integer',
            'php_upload_mb' => 'integer',
            'php_max_children' => 'integer',
            'php_extensions' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(SiteRule::class);
    }

    public function subdomains(): HasMany
    {
        return $this->hasMany(Subdomain::class);
    }
}
