<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['filename', 'kind', 'website_id', 'size', 'has_system', 'verified_at', 'offsite_at'])]
class Backup extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'has_system' => 'boolean',
            'verified_at' => 'datetime',
            'offsite_at' => 'datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function path(): string
    {
        return rtrim((string) config('panel.backup_dir'), '/').'/'.basename($this->filename);
    }

    public function isFull(): bool
    {
        return $this->kind === 'full';
    }

    /**
     * A full backup from version 1.14.0 holds mail, DNS, Apache, cron and the
     * panel database. An older file holds only the sites.
     */
    public function hasServerData(): bool
    {
        return $this->isFull() && (bool) $this->has_system;
    }
}
