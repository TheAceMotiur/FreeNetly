<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DomainTld extends Model
{
    protected $fillable = [
        'tld',
        'registration_cost',
        'renewal_cost',
        'transfer_cost',
        'price',
        'renewal_price',
        'transfer_price',
        'label',
        'is_highlight',
        'is_custom_price',
        'is_active',
        'sort_order',
        'imported_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registration_cost' => 'float',
            'renewal_cost' => 'float',
            'transfer_cost' => 'float',
            'price' => 'float',
            'renewal_price' => 'float',
            'transfer_price' => 'float',
            'is_highlight' => 'boolean',
            'is_custom_price' => 'boolean',
            'is_active' => 'boolean',
            'imported_at' => 'datetime',
        ];
    }
}
