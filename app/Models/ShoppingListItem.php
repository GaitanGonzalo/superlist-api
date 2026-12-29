<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShoppingListItem extends Model
{
    public const UNIT_UNITS = 'u';
    public const UNIT_KG = 'kg';
    public const UNIT_G = 'g';
    public const UNIT_L = 'l';

    /**
     * @var list<string>
     */
    public const ALLOWED_UNITS = [
        self::UNIT_UNITS,
        self::UNIT_KG,
        self::UNIT_G,
        self::UNIT_L,
    ];

    protected $fillable = [
        'id',
        'uuid',
        'shopping_list_id',
        'product_id',
        'name',
        'quantity',
        'unit',
        'price',
        'is_purchased',
        'deleted',
    ];

    protected $hidden = [
        'deleted',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'price' => 'float',
        ];
    }

    public function shoppingList()
    {
        return $this->belongsTo(ShoppingList::class);
    }

    public function product()
    {
        return $this->belongsTo(Products::class, 'product_id');
    }
}
