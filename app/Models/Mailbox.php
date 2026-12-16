<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['website_id', 'user_id', 'email', 'password', 'webmail_password', 'dav_password', 'quota_mb', 'active', 'suspended', 'boxtrapper_enabled', 'boxtrapper_senders', 'autoresponder_enabled', 'autoresponder_subject', 'autoresponder_body', 'autoresponder_until'])]
#[Hidden(['password', 'webmail_password', 'dav_password'])]
class Mailbox extends Model
{
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'suspended' => 'boolean',
            'webmail_password' => 'encrypted',
            'dav_password' => 'encrypted',
            'boxtrapper_enabled' => 'boolean',
            'autoresponder_enabled' => 'boolean',
            'autoresponder_until' => 'date',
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
