<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rubro extends Model
{
    protected $table = 'rubros';

    protected $fillable = [
        'category_id',
        'name',
        'user_creator_id',
        'deleted',
    ];

    protected $hidden = [
        'deleted',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function subrubros()
    {
        return $this->hasMany(Subrubro::class, 'rubro_id')->where('deleted', 0);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_creator_id');
    }
}
