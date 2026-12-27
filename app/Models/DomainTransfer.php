<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DomainTransfer extends Model
{
    public const STATUSES = ['pending', 'submitted', 'in_progress', 'code_ready', 'completed', 'failed', 'cancelled'];

    protected $fillable = [
        'user_id',
        'domain_id',
        'order_id',
        'type',
        'domain_name',
        'auth_code',
        'status',
        'registrar',
        'registrar_order_id',
        'message',
        'requested_at',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'auth_code' => 'encrypted',
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected $hidden = ['auth_code'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => $this->type === 'out' ? 'Waiting for staff' : 'Waiting for payment',
            'submitted' => 'Sent to registrar',
            'in_progress' => 'In progress',
            'code_ready' => 'Transfer code ready',
            'completed' => 'Completed',
            'failed' => 'Failed',
            'cancelled' => 'Cancelled',
            default => ucfirst($this->status),
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['pending', 'submitted', 'in_progress', 'code_ready'], true);
    }
}
