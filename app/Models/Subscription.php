<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    public const STATUS_TRIAL = 'trial';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_GRACE = 'grace';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_REVOKED = 'revoked';

    /**
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_TRIAL,
        self::STATUS_ACTIVE,
        self::STATUS_GRACE,
        self::STATUS_CANCELLED,
        self::STATUS_EXPIRED,
        self::STATUS_REVOKED,
    ];

    protected $table = 'subscriptions';

    protected $fillable = [
        'user_id',
        'plan_code',
        'status',
        'started_at',
        'expires_at',
        'cancelled_at',
        'revoked_at',
        'revoke_reason',
        'revoked_by',
        'provider',
        'external_ref',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function scopeEffectivelyActive(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $reference = $now ?? now();

        return $query->where(function (Builder $q) use ($reference) {
            $q->where('status', self::STATUS_GRACE)
                ->orWhere(function (Builder $activeOrTrial) use ($reference) {
                    $activeOrTrial->whereIn('status', [self::STATUS_ACTIVE, self::STATUS_TRIAL])
                        ->where(function (Builder $exp) use ($reference) {
                            $exp->whereNull('expires_at')
                                ->orWhere('expires_at', '>', $reference);
                        });
                });
        });
    }

    public function isRevoked(): bool
    {
        return $this->status === self::STATUS_REVOKED;
    }

    public function isEffectivelyActive(?CarbonInterface $now = null): bool
    {
        $reference = $now ?? now();

        if ($this->status === self::STATUS_GRACE) {
            return true;
        }

        if (in_array($this->status, [self::STATUS_ACTIVE, self::STATUS_TRIAL], true)) {
            return $this->expires_at === null || $this->expires_at->greaterThan($reference);
        }

        return false;
    }
}
