<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductsPricesStores extends Model
{
    public const STATUS_VALID = 'valid';
    public const STATUS_FLAGGED_OUTLIER = 'flagged_outlier';
    public const STATUS_REJECTED = 'rejected';

    protected $table = 'products_prices_stores';

    protected $fillable = [
        'user_id',
        'store_id',
        'product_id',
        'price',
        'is_active',
        'recorded_at',
        'validation_status',
        'anomaly_reason',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'float',
            'is_active' => 'boolean',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function scopeActiveValid($query)
    {
        return $query->where('is_active', true)
            ->where('validation_status', self::STATUS_VALID);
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
