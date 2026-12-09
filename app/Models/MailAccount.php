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
 * @property string|null $autoresponder
 * @property string|null $autoresponder_subject
 * @property bool $spam_filter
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
    'autoresponder',
    'autoresponder_subject',
    'spam_filter',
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
        ];
    }
}
