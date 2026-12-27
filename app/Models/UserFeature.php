<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserFeature extends Model
{
    public const GROUP_OVERRIDE_INHERIT = 'inherit';
    public const GROUP_OVERRIDE_GROUPED = 'grouped';
    public const GROUP_OVERRIDE_UNGROUPED = 'ungrouped';

    /**
     * @var list<string>
     */
    public const GROUP_OVERRIDE_MODES = [
        self::GROUP_OVERRIDE_INHERIT,
        self::GROUP_OVERRIDE_GROUPED,
        self::GROUP_OVERRIDE_UNGROUPED,
    ];

    protected $table = 'user_features';

    protected $fillable = [
        'user_id',
        'feature_id',
        'enabled',
        'group_override_mode',
        'menu_group_id',
        'menu_order',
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
            'menu_group_id' => 'integer',
            'menu_order' => 'integer',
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

    public function menuGroup(): BelongsTo
    {
        return $this->belongsTo(MenuGroup::class, 'menu_group_id');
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
