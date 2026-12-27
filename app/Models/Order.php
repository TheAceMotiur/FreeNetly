<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    public const STATUSES = ['pending', 'active', 'cancelled'];

    protected $fillable = [
        'invoice_id',
        'user_id',
        'hosting_plan_id',
        'type',
        'domain',
        'item_name',
        'amount',
        'status',
        'renews_at',
        'renewal_reminded_at',
        'polar_subscription_id',
        'auto_renew',
        'auto_renew_noticed_at',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'meta' => 'array',
            'renews_at' => 'datetime',
            'renewal_reminded_at' => 'datetime',
            'auto_renew' => 'boolean',
            'auto_renew_noticed_at' => 'datetime',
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

    public function statusLabel(): string
    {
        return ucfirst($this->status);
    }
}
