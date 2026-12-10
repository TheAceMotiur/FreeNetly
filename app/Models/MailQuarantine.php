<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One held message. A mailbox with the spam filter on moves mail here when its
 * score reaches the mailbox threshold, instead of throwing it away.
 *
 * @property int $id
 * @property int $mail_account_id
 * @property int|null $user_id
 * @property string|null $path
 * @property string|null $sender
 * @property string|null $subject
 * @property int $score
 * @property int $size_bytes
 * @property string $status
 */
#[Fillable(['mail_account_id', 'user_id', 'path', 'sender', 'subject', 'score', 'size_bytes', 'status', 'created_at'])]
class MailQuarantine extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $table = 'mail_quarantine';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'size_bytes' => 'integer',
            'created_at' => 'datetime',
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
