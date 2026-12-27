<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserFeature extends Model
{
    protected $table = 'user_features';

    protected $fillable = [
        'user_id',
        'feature_id',
        'enabled',
        'expires_at',
        'reason',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'feature_id' => 'integer',
            'enabled' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class, 'feature_id');
    }

    public function isExpired(?CarbonInterface $now = null): bool
    {
        if ($this->expires_at === null) {
            return false;
        }

        return $this->expires_at->lessThanOrEqualTo($now ?? now());
    }

    public function scopeUnexpired(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $reference = $now ?? now();

        return $query->where(function (Builder $q) use ($reference) {
            $q->whereNull('expires_at')
                ->orWhere('expires_at', '>', $reference);
        });
    }
}
