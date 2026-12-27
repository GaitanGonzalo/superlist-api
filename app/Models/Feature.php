<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Feature extends Model
{
    protected $table = 'features';

    protected $fillable = [
        'key',
        'name',
        'description',
        'category',
        'default_enabled',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_enabled' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function userFeatures(): HasMany
    {
        return $this->hasMany(UserFeature::class, 'feature_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
