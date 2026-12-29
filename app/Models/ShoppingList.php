<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class ShoppingList extends Model
{
    protected $fillable = [
        'uuid',
        'user_id',
        'store_id',
        'store_name',
        'store_address',
        'purchase_date',
        'is_finished',
        'finished_at',
        'total_spent',
        'actual_total',
        'created_at',
        'deleted'
    ];
    protected $hidden = [
        'deleted'
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date:Y-m-d',
        ];
    }

    /**
     * Resolve the observation timestamp used when recording immutable price events
     * for items on this shopping list.
     */
    public function effectivePriceRecordedAt(): Carbon
    {
        if ($this->purchase_date !== null) {
            $purchaseDate = $this->purchase_date instanceof Carbon
                ? $this->purchase_date->copy()
                : Carbon::parse((string) $this->purchase_date);

            if ($purchaseDate->isSameDay(now())) {
                return now();
            }

            return $purchaseDate->setTime(12, 0, 0);
        }

        if ($this->created_at !== null) {
            return $this->created_at instanceof Carbon
                ? $this->created_at->copy()
                : Carbon::parse((string) $this->created_at);
        }

        return now();
    }

    public function items()
    {
        return $this->hasMany(ShoppingListItem::class);
    }

    public function store()
    {
        return $this->belongsTo(Stores::class, 'store_id');
    }
}
