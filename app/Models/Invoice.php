<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'number', 'currency', 'amount_cents', 'status', 'lines', 'due_at', 'paid_at'])]
class Invoice extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'lines' => 'array',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function amount(): string
    {
        return $this->currency.' '.number_format($this->amount_cents / 100, 2);
    }

    /**
     * @return BelongsTo<User, covariant $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
