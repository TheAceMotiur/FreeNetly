<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    public const STATUSES = ['unpaid', 'paid', 'cancelled'];

    public const PAYMENT_METHODS = [
        'bank_transfer' => 'Bank transfer',
        'card' => 'Card',
        'paypal' => 'PayPal',
        'polar' => 'Polar',
        'cash' => 'Cash',
        'other' => 'Other',
    ];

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
        'payment_method',
        'payment_reference',
        'polar_checkout_id',
        'payment_note',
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

    public function paymentMethodLabel(): ?string
    {
        if (! $this->payment_method) {
            return null;
        }

        return self::PAYMENT_METHODS[$this->payment_method] ?? ucfirst(str_replace('_', ' ', $this->payment_method));
    }

    public function isOverdue(): bool
    {
        return $this->status === 'unpaid'
            && $this->due_date !== null
            && $this->due_date->lt(today());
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

    /**
     * Apply paid renewal orders: extend domain expiry dates and hosting renewal dates.
     * Returns the number of renewal orders that were applied.
     */
    public function applyRenewals(): int
    {
        $count = 0;

        foreach ($this->orders()->where('status', 'pending')->get() as $order) {
            $meta = $order->meta ?? [];

            if (empty($meta['renewal'])) {
                continue;
            }

            $targetId = $meta['target_id'] ?? null;
            $years = max(1, (int) ($meta['years'] ?? 1));

            if (($meta['target_type'] ?? null) === 'domain') {
                $domain = Domain::find($targetId);

                if ($domain && $domain->user_id === $order->user_id) {
                    $base = $domain->expires_at && $domain->expires_at->isFuture()
                        ? $domain->expires_at->copy()
                        : now();

                    $domain->update(['expires_at' => $base->addYears($years)]);
                }
            } elseif (($meta['target_type'] ?? null) === 'hosting') {
                $original = Order::find($targetId);

                if ($original && $original->user_id === $order->user_id) {
                    $base = $original->renews_at && $original->renews_at->isFuture()
                        ? $original->renews_at->copy()
                        : now();

                    $original->update(['renews_at' => $base->addMonth()]);

                    if ($order->hosting_plan_id === null) {
                        $order->hosting_plan_id = $original->hosting_plan_id;
                    }
                }
            }

            $order->status = 'active';
            $order->save();
            $count++;
        }

        return $count;
    }
}
