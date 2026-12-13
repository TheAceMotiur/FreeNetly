<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['website_id', 'user_id', 'email', 'password', 'quota_mb', 'active'])]
#[Hidden(['password'])]
class Mailbox extends Model
{
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'quota_mb' => 'integer',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function localPart(): string
    {
        return strstr($this->email, '@', true) ?: $this->email;
    }
}
