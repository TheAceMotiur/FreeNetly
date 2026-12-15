<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'mailbox_id', 'field', 'operator', 'value', 'action', 'target'])]
class MailFilter extends Model
{
    public const FIELDS = ['from', 'to', 'subject', 'any'];

    public const OPERATORS = ['contains', 'is', 'starts'];

    public const ACTIONS = ['move', 'discard', 'redirect'];

    public static array $labels = [
        'from' => 'From',
        'to' => 'To',
        'subject' => 'Subject',
        'any' => 'From, To or Subject',
        'contains' => 'contains',
        'is' => 'is',
        'starts' => 'starts with',
        'move' => 'Move to folder',
        'discard' => 'Delete the message',
        'redirect' => 'Forward to',
    ];

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
