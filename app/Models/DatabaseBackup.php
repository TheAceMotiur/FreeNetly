<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['managed_database_id', 'filename', 'size', 'offsite_at'])]
class DatabaseBackup extends Model
{
    protected $table = 'database_backups';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'offsite_at' => 'datetime',
        ];
    }

    public function database(): BelongsTo
    {
        return $this->belongsTo(ManagedDatabase::class, 'managed_database_id');
    }

    public function path(): string
    {
        return rtrim((string) config('panel.backup_dir'), '/').'/'.basename($this->filename);
    }
}
