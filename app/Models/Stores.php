<?php

namespace App\Models;

use App\Support\TextNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Stores extends Model
{
    protected $fillable = [
        'name',
        'uuid',
        'user_creator_id',
        'razon_social',
        'address',
        'address_number',
        'is_subsidiary',
        'cp',
        'identification_number',
        'country_id',
        'state_id',
        'location_id'
    ];

    protected $hidden = [
        'deleted'
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_creator_id');
    }

    protected static function booted()
    {
        static::creating(function ($store) {
            if (empty($store->uuid)) {
                $store->uuid = (string) Str::uuid();
            }
        });

        static::saving(function ($store) {
            foreach (['name', 'razon_social', 'address', 'cp'] as $field) {
                if (is_string($store->{$field})) {
                    $store->{$field} = TextNormalizer::upper($store->{$field});
                }
            }
        });
    }
}
