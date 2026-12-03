<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subrubro extends Model
{
    protected $table = 'subrubros';

    protected $fillable = [
        'rubro_id',
        'name',
        'user_creator_id',
        'deleted',
    ];

    protected $hidden = [
        'deleted',
    ];

    public function rubro()
    {
        return $this->belongsTo(Rubro::class, 'rubro_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_creator_id');
    }
}
