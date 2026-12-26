<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    public const TYPES = ['percent', 'fixed'];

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

    /**
     * Why this coupon cannot be used for the given subtotal. Null means it can be used.
     */
    public function problem(float $subtotal): ?string
    {
        if (! $this->is_active) {
            return 'This promo code is not active.';
        }

        if ($this->expires_at !== null && $this->expires_at->lt(today())) {
            return 'This promo code has expired.';
        }

        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return 'This promo code has reached its limit.';
        }

        if ($this->min_total !== null && $subtotal < (float) $this->min_total) {
            return 'This promo code needs a minimum order of $'.number_format((float) $this->min_total, 2).'.';
        }

        return null;
    }

    public function discountFor(float $subtotal): float
    {
        if ($this->problem($subtotal) !== null) {
            return 0.0;
        }

        $discount = $this->type === 'percent'
            ? $subtotal * ((float) $this->value / 100)
            : (float) $this->value;

        return round(min($discount, $subtotal), 2);
    }

    public function valueLabel(): string
    {
        if ($this->type === 'percent') {
            return rtrim(rtrim(number_format((float) $this->value, 2, '.', ''), '0'), '.').'%';
        }

        return '$'.number_format((float) $this->value, 2);
    }
}
