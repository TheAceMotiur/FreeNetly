<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'website_id', 'prefix', 'domain', 'root', 'https', 'dns_record_id'])]
class Subdomain extends Model
{
    protected function casts(): array
    {
        return [
            'https' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function documentRoot(): string
    {
        return rtrim((string) $this->website?->document_root, '/').'/'.ltrim($this->root, '/');
    }
}
