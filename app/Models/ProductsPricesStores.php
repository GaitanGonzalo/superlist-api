<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductsPricesStores extends Model
{
    protected $table = 'products_prices_stores';

    protected $fillable = [
        'user_id',
        'store_id',
        'product_id',
        'price',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'float',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function product()
    {
        return $this->belongsTo(Products::class, 'product_id');
    }

    public function store()
    {
        return $this->belongsTo(Stores::class, 'store_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
