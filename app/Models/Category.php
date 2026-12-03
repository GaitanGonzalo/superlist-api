<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $table = 'categories';

    protected $fillable = [
        'name',
        'user_creator_id',
        'deleted',
    ];

    protected $hidden = [
        'deleted',
    ];

    public function rubros()
    {
        return $this->hasMany(Rubro::class, 'category_id')->where('deleted', 0);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_creator_id');
    }
}
