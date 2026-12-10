<?php

namespace App\Models;

use App\Enums\ResourceStatus;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $email
 * @property string $domain
 * @property int $quota_mb
 * @property string $password
 * @property string|null $forward_to
 * @property bool $forwarder
 * @property string|null $autoresponder
 * @property string|null $autoresponder_subject
 * @property bool $spam_filter
 * @property Carbon|null $send_blocked_at
 * @property ResourceStatus $status
 * @property int|null $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'email',
    'domain',
    'quota_mb',
    'password',
    'forward_to',
    'forwarder',
    'autoresponder',
    'autoresponder_subject',
    'spam_filter',
    'disk_used_mb',
    'usage_checked_at',
    'quota_warned_at',
    'daily_send_limit',
    'is_catch_all',
    'suspended_reason',
    'send_blocked_at',
    'spam_score',
    'status',
])]
#[Hidden(['password'])]
class MailAccount extends Model
{
    use HasFactory, OwnedByUser;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ResourceStatus::class,
            'password' => 'encrypted',
            'quota_mb' => 'integer',
            'spam_filter' => 'boolean',
            'forwarder' => 'boolean',
            'disk_used_mb' => 'integer',
            'usage_checked_at' => 'datetime',
            'quota_warned_at' => 'datetime',
            'daily_send_limit' => 'integer',
            'is_catch_all' => 'boolean',
            'spam_score' => 'integer',
            'send_blocked_at' => 'datetime',
        ];
    }
}
