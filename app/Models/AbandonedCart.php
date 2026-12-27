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
        'restored_at',
        'converted_at',
    ];

    protected function casts(): array
    {
        return [
            'cart' => 'array',
            'reminded_at' => 'datetime',
            'restored_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }
}
