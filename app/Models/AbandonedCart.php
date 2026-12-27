<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AbandonedCart extends Model
{
    protected $fillable = [
        'token',
        'email',
        'cart',
        'coupon_code',
        'reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'cart' => 'array',
            'reminded_at' => 'datetime',
        ];
    }
}
