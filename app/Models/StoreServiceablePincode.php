<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreServiceablePincode extends Model
{
    protected $fillable = [
        'pincode',
        'city',
        'state',
        'cod_available',
        'shipping_fee',
        'delivery_days_min',
        'delivery_days_max',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cod_available' => 'boolean',
            'is_active' => 'boolean',
            'shipping_fee' => 'decimal:2',
            'delivery_days_min' => 'integer',
            'delivery_days_max' => 'integer',
        ];
    }
}
