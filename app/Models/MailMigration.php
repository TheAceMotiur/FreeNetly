<?php

namespace App\Models;

use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $mail_account_id
 * @property string $source_host
 * @property int $source_port
 * @property string $source_user
 * @property string $status
 * @property int $messages
 * @property int $expected_messages
 * @property Carbon|null $resumed_at
 * @property string|null $log
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'mail_account_id',
    'source_host',
    'source_port',
    'source_user',
    'source_password',
    'status',
    'messages',
    'expected_messages',
    'log',
    'started_at',
    'finished_at',
    'resumed_at',
])]
#[Hidden(['source_password'])]
class MailMigration extends Model
{
    use OwnedByUser;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_password' => 'encrypted',
            'source_port' => 'integer',
            'messages' => 'integer',
            'expected_messages' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'resumed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<MailAccount, covariant $this>
     */
    public function mailAccount(): BelongsTo
    {
        return $this->belongsTo(MailAccount::class);
    }
}
