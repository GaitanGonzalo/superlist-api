<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
        'is_menu',
        'menu_route',
        'menu_icon',
        'menu_group_id',
        'menu_order',
        'required_permission',
    ];

    protected function casts(): array
    {
        return [
            'default_enabled' => 'boolean',
            'is_active' => 'boolean',
            'is_menu' => 'boolean',
            'menu_group_id' => 'integer',
            'menu_order' => 'integer',
        ];
    }

    public function userFeatures(): HasMany
    {
        return $this->hasMany(UserFeature::class, 'feature_id');
    }

    public function menuGroup(): BelongsTo
    {
        return $this->belongsTo(MenuGroup::class, 'menu_group_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeMenus(Builder $query): Builder
    {
        return $query->where('is_menu', true);
    }
}
