<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    public const STATUSES = ['unpaid', 'paid', 'cancelled'];

    protected $fillable = [
        'user_id',
        'number',
        'amount',
        'discount',
        'coupon_code',
        'status',
        'due_date',
        'paid_at',
        'cancelled_at',
        'reminded_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'discount' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function statusLabel(): string
    {
        return ucfirst($this->status);
    }

    /**
     * Cancel every pending order on this invoice and release reserved domains.
     * Returns the number of orders that were cancelled.
     */
    public function cancelPending(): int
    {
        $count = 0;

        foreach ($this->orders()->where('status', 'pending')->get() as $order) {
            Domain::where('order_id', $order->id)->where('status', 'pending')->delete();
            $order->update(['status' => 'cancelled']);
            $count++;
        }

        return $count;
    }
}
