<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'name',
    'disk_mb',
    'bandwidth_mb',
    'ftp_accounts',
    'mysql_databases',
    'addon_domains',
    'parked_domains',
    'is_default',
    'reseller_allowed',
    'mailboxes',
    'mail_aliases',
    'backups',
])]
class HostingPackage extends Model
{
    protected $table = 'hosting_packages';

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'reseller_allowed' => 'boolean',
            'disk_mb' => 'integer',
            'bandwidth_mb' => 'integer',
            'ftp_accounts' => 'integer',
            'mysql_databases' => 'integer',
            'addon_domains' => 'integer',
            'parked_domains' => 'integer',
            'mailboxes' => 'integer',
            'mail_aliases' => 'integer',
            'backups' => 'integer',
        ];
    }

    public static function default(): ?self
    {
        return static::where('is_default', true)->first()
            ?? static::orderBy('id')->first();
    }

    /**
     * The primary domain is not an addon domain. One website row is always
     * the primary domain, so the extra rows are the addon domains.
     */
    public function maxWebsites(): int
    {
        return $this->addon_domains + 1;
    }
}
