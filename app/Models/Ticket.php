<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Ticket extends Model
{
    public const STATUSES = ['open', 'answered', 'closed'];

    public const PRIORITIES = ['low', 'normal', 'high'];

    protected $fillable = [
        'user_id',
        'subject',
        'status',
        'priority',
        'closed_at',
        'sla_due_at',
        'first_responded_at',
        'sla_alerted_at',
    ];

    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'sla_due_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'sla_alerted_at' => 'datetime',
        ];
    }

    /**
     * True when the ticket still waits for the first staff reply and the
     * reply time target has passed.
     */
    public function isSlaOverdue(): bool
    {
        return $this->status !== 'closed'
            && $this->first_responded_at === null
            && $this->sla_due_at !== null
            && $this->sla_due_at->isPast();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(TicketFeedback::class);
    }

    public function statusLabel(): string
    {
        return ucfirst($this->status);
    }

    public function priorityLabel(): string
    {
        return ucfirst($this->priority);
    }
}
