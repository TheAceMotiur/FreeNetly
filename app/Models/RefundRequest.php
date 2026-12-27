<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundRequest extends Model
{
    public const STATUSES = ['pending', 'approved', 'declined', 'withdrawn'];

    public const TYPES = ['refund', 'cancel'];

    protected $fillable = [
        'user_id',
        'invoice_id',
        'order_id',
        'type',
        'reason',
        'status',
        'amount',
        'admin_note',
        'refund_reference',
        'processed_by',
        'processed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'processed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function statusLabel(): string
    {
        return ucfirst($this->status);
    }

    public function typeLabel(): string
    {
        return $this->type === 'cancel' ? 'Cancel service' : 'Refund';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
