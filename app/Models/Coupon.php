<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = [
        'code',
        'type',
        'value',
        'min_total',
        'expires_at',
        'max_uses',
        'used_count',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_total' => 'decimal:2',
            'expires_at' => 'date',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lt(today());
    }

    public function isExhausted(): bool
    {
        return $this->max_uses !== null && $this->used_count >= $this->max_uses;
    }

    public function isValidFor(float $subtotal): bool
    {
        if (! $this->is_active || $this->isExpired() || $this->isExhausted()) {
            return false;
        }

        if ($subtotal <= 0) {
            return false;
        }

        return $this->min_total === null || $subtotal >= (float) $this->min_total;
    }

    public function discountFor(float $subtotal): float
    {
        $value = (float) $this->value;
        $discount = $this->type === 'fixed' ? $value : $subtotal * $value / 100;

        return round(min(max($discount, 0.0), $subtotal), 2);
    }

    public function label(): string
    {
        if ($this->type === 'fixed') {
            return '$'.number_format((float) $this->value, 2);
        }

        return rtrim(rtrim(number_format((float) $this->value, 2, '.', ''), '0'), '.').'%';
    }
}
